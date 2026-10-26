<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsAuditLog;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsAuditLogger;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Support\Analytics\PatientIdMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsDrillThroughController extends Controller
{
    private const EXPORT_LIMIT = 50000;

    public function __construct(
        private AnalyticsQueryService $analytics,
        private AnalyticsAuditLogger $audit,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        [$filters, $options, $meta] = $this->resolve($request);
        $reveal = $this->wantsReveal($request);

        $page = $this->analytics->drillThrough(
            $filters,
            $options,
            (string) $request->query('sort', 'consulted_at'),
            (string) $request->query('dir', 'desc'),
        )->withQueryString();

        $rows = $page->getCollection();

        if ($reveal) {
            $full = $this->analytics->fullPatientIds($rows->pluck('consultation_id')->all());
            $page->setCollection($rows->map(fn (array $row) => $row + ['patient_id_full' => $full[$row['consultation_id']] ?? null]));
            $this->audit->log($request, AnalyticsAuditLog::ACTION_ID_REVEALED, $this->auditFilters($filters, $options), $rows->count());
        }

        // Count the visit to the list once, not again for every page or sort click.
        if ((int) $request->query('page', 1) <= 1 && ! $request->query('sort') && ! $reveal) {
            $this->audit->log($request, AnalyticsAuditLog::ACTION_DRILL_THROUGH_OPENED, $this->auditFilters($filters, $options), $page->total());
        }

        $props = [
            'title' => $meta['title'],
            'rows' => $page,
            'filters' => $filters->toQuery(),
            'drill' => $meta['drill'],
            'rangeLabel' => $meta['rangeLabel'],
            'window' => ['start' => $filters->window()[0]->toDateString(), 'end' => $filters->window()[1]->toDateString()],
            'options' => $this->analytics->filterOptions(),
            'sort' => (string) $request->query('sort', 'consulted_at'),
            'dir' => (string) $request->query('dir', 'desc'),
            'revealed' => $reveal,
            'canReveal' => $this->canReveal($request),
            'canOpenRecord' => $this->canReveal($request) && $this->hasAnyPermission($request, ['clinical_triage', 'consultation_dispensing']),
            'provenance' => $this->analytics->provenance(),
        ];

        // The dashboard's drill-through modal fetches this same payload with
        // Accept: application/json instead of visiting the page, so opening
        // it never navigates away from the dashboard. The full Inertia page
        // keeps working unchanged for direct links and bookmarks.
        if ($request->wantsJson()) {
            return response()->json($props);
        }

        return Inertia::render('ClinicStaff/DrillThrough', $props);
    }

    public function export(Request $request): StreamedResponse
    {
        [$filters, $options] = $this->resolve($request);
        $reveal = $this->wantsReveal($request);

        $page = 1;
        $rows = collect();
        do {
            $request->query->set('page', $page);
            $chunk = $this->analytics->drillThrough($filters, $options, (string) $request->query('sort', 'consulted_at'), (string) $request->query('dir', 'desc'), 500);
            $rows = $rows->concat($chunk->getCollection());
            $page++;
        } while ($chunk->hasMorePages() && $rows->count() < self::EXPORT_LIMIT);

        $full = $reveal ? $this->analytics->fullPatientIds($rows->pluck('consultation_id')->all()) : [];

        $this->audit->log($request, AnalyticsAuditLog::ACTION_CSV_EXPORTED, $this->auditFilters($filters, $options), $rows->count());
        if ($reveal) {
            $this->audit->log($request, AnalyticsAuditLog::ACTION_ID_REVEALED, $this->auditFilters($filters, $options), $rows->count());
        }

        $headers = ['Date and time', 'Consultation ID', 'Patient ID', 'Patient type', 'College or office', 'Symptoms', 'Branch', 'Source', 'Attending staff'];

        return response()->streamDownload(function () use ($rows, $headers, $reveal, $full) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map([$this, 'csvSafe'], [
                    $row['consulted_at'],
                    $row['consultation_id'],
                    $reveal ? ($full[$row['consultation_id']] ?? $row['patient_id']) : $row['patient_id'],
                    $row['patient_type'],
                    $row['unit'],
                    implode('; ', $row['symptoms']),
                    $row['branch'],
                    $row['source'],
                    $row['staff'] ?? 'Not recorded',
                ]));
            }
            fclose($out);
        }, 'outbreak-analytics-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Opens the clinical record behind a drill-through row. Only roles allowed
     * to see full IDs get this link, because the clinical page is opened by
     * patient number; each use is audit logged as an ID reveal.
     */
    public function record(Request $request, int $consultation): RedirectResponse
    {
        abort_unless($this->canReveal($request), 403);

        $appointment = StudentAppointment::findOrFail($consultation);
        $this->audit->log($request, AnalyticsAuditLog::ACTION_ID_REVEALED, ['consultation_id' => $consultation], 1);

        return redirect()->route('clinical.triage.index', [
            'student_number' => $appointment->student_number ?? $appointment->employee_number,
        ]);
    }

    /**
     * @return array{0: AnalyticsFilters, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    private function resolve(Request $request): array
    {
        $filters = AnalyticsFilters::fromRequest($request);
        $options = [];
        $drill = ['metric' => 'cases', 'day' => null];
        $title = 'Cases';

        if ($request->query('metric') === 'today') {
            // Consultations Today: every completed consultation today. Symptoms and the date range do not apply.
            $filters = $filters->with(['symptoms' => []]);
            $options = ['today' => true, 'cases' => false];
            $drill['metric'] = 'today';
            $title = 'Consultations today';
        } elseif (is_string($day = $request->query('day')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $options = ['day' => $day];
            $drill['day'] = $day;
            $title = 'Cases on '.date('M j, Y', strtotime($day));
        }

        return [$filters, $options, [
            'title' => $title,
            'drill' => $drill,
            'rangeLabel' => $filters->rangeLabel(),
        ]];
    }

    private function wantsReveal(Request $request): bool
    {
        if (! $request->boolean('reveal')) {
            return false;
        }

        abort_unless($this->canReveal($request), 403);

        return true;
    }

    private function canReveal(Request $request): bool
    {
        return PatientIdMasker::canReveal($request->user()?->clinicStaff?->role);
    }

    /** @param  array<int, string>  $keys */
    private function hasAnyPermission(Request $request, array $keys): bool
    {
        $permissions = app(\App\Services\Rbac\PermissionResolver::class)->resolve($request->user()->clinicStaff);

        return count(array_intersect($keys, $permissions)) > 0;
    }

    /** Spreadsheet formula characters at the start of a cell are neutralised. */
    private function csvSafe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private function auditFilters(AnalyticsFilters $filters, array $options): array
    {
        return $filters->toQuery() + array_filter(['day' => $options['day'] ?? null, 'today' => $options['today'] ?? null]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsAuditLog;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsAuditLogger;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Rbac\PermissionResolver;
use App\Services\Reports\DocumentBuilder;
use App\Services\Reports\PageSetup;
use App\Services\Reports\PdfExporter;
use App\Services\Reports\XlsxExporter;
use App\Support\Analytics\AnalyticsTables;
use App\Support\Analytics\PatientIdMasker;
use App\Support\Reports\ReportRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AnalyticsDrillThroughController extends Controller
{
    public function __construct(
        private AnalyticsQueryService $analytics,
        private AnalyticsAuditLogger $audit,
        private DocumentBuilder $documentBuilder,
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
            'approvers' => DocumentBuilder::approvers(),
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

    public function export(Request $request): HttpResponse
    {
        [$filters, $options, $meta] = $this->resolve($request);
        $reveal = $this->wantsReveal($request);
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $cap = $format === 'pdf' ? DocumentBuilder::PDF_ROW_CAP : DocumentBuilder::XLSX_ROW_CAP;

        $page = 1;
        $rows = collect();
        $total = 0;
        do {
            $request->query->set('page', $page);
            $chunk = $this->analytics->drillThrough($filters, $options, (string) $request->query('sort', 'consulted_at'), (string) $request->query('dir', 'desc'), 500);
            $total = $chunk->total();
            $rows = $rows->concat($chunk->getCollection());
            $page++;
        } while ($chunk->hasMorePages() && $rows->count() < $cap);

        $rows = $rows->take($cap);

        $full = $reveal ? $this->analytics->fullPatientIds($rows->pluck('consultation_id')->all()) : [];

        // A print request still generates a real PDF through the normal format=pdf
        // path; only the audit label differs, so Print is never a second export path.
        $auditFormat = $request->boolean('print') ? 'print' : $format;

        $this->audit->log($request, AnalyticsAuditLog::ACTION_DRILL_EXPORTED, $this->auditFilters($filters, $options) + ['format' => $auditFormat], $rows->count());
        if ($reveal) {
            $this->audit->log($request, AnalyticsAuditLog::ACTION_ID_REVEALED, $this->auditFilters($filters, $options), $rows->count());
        }

        $columns = [
            ['key' => 'consulted_at', 'label' => 'Date and Time'],
            ['key' => 'consultation_id', 'label' => 'Consultation ID'],
            ['key' => 'patient_id', 'label' => 'Patient ID'],
            ['key' => 'patient_type', 'label' => 'Patient Type'],
            ['key' => 'unit', 'label' => 'College or Office'],
            ['key' => 'symptoms', 'label' => 'Symptoms'],
            ['key' => 'branch', 'label' => 'Branch'],
            ['key' => 'source', 'label' => 'Source'],
            ['key' => 'staff', 'label' => 'Attending Staff'],
        ];

        $data = $rows->map(fn (array $r) => [
            'consulted_at' => $r['consulted_at'],
            'consultation_id' => $r['consultation_id'],
            'patient_id' => $reveal ? ($full[$r['consultation_id']] ?? $r['patient_id']) : $r['patient_id'],
            'patient_type' => $r['patient_type'],
            'unit' => $r['unit'],
            'symptoms' => implode('; ', $r['symptoms']),
            'branch' => $r['branch'] ?? 'Not recorded',
            'source' => $r['source'],
            'staff' => $r['staff'] ?? 'Not recorded',
        ])->values()->all();

        [$windowStart, $windowEnd] = $filters->window();
        $range = $meta['drill']['day']
            ? ReportRange::fromInput($meta['drill']['day'], $meta['drill']['day'])
            : new ReportRange($windowStart, $windowEnd);

        $doc = $this->documentBuilder->fromRows(
            title: $meta['title'],
            range: $range,
            columns: $columns,
            rows: $data,
            totalRows: $total,
            filterLines: [$reveal ? 'Full patient IDs' : 'Patient IDs masked'],
            approverId: $request->integer('approved_by') ?: null,
            showApproved: $request->boolean('show_approved', true),
            branchLabel: $this->branchLabel($filters->branches),
        );

        $setup = PageSetup::fromRequest($request, 'landscape');   // wide table, landscape by default
        $name = 'outbreak-analytics-'.now()->format('Ymd-His');

        return $format === 'pdf'
            ? (new PdfExporter)->render($doc, $setup)->stream("{$name}.pdf")
            : response()->streamDownload(fn () => (new XlsxExporter)->render($doc, $setup)->save('php://output'), "{$name}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
    }

    /** @param  list<int>  $branchKeys */
    private function branchLabel(array $branchKeys): string
    {
        if ($branchKeys === []) {
            return 'All Branches';
        }

        return DB::table(AnalyticsTables::table(AnalyticsTables::DIM_BRANCH))
            ->whereIn('branch_key', $branchKeys)
            ->orderBy('name')
            ->pluck('name')
            ->implode(', ');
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
        $permissions = app(PermissionResolver::class)->resolve($request->user()->clinicStaff);

        return count(array_intersect($keys, $permissions)) > 0;
    }

    private function auditFilters(AnalyticsFilters $filters, array $options): array
    {
        return $filters->toQuery() + array_filter(['day' => $options['day'] ?? null, 'today' => $options['today'] ?? null]);
    }
}

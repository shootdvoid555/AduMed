<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicTrafficStatus;
use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The patient's landing page: what is coming up, and what the clinic told
 * them to do afterwards.
 *
 * The second half matters most. Medicine-intake instructions are recorded by
 * staff during a consultation and, until this page existed, lived only in the
 * staff-side triage screens — invisible to the person expected to follow them.
 */
class PatientHomeController extends Controller
{
    use ResolvesPatient;

    /**
     * Statuses that still represent a commitment the patient should show up
     * for. Cancelled and rejected appointments are not "upcoming".
     *
     * 'rescheduled' is deliberately absent: its scheduled_at still points at
     * the time the clinic is trying to move away from, so listing it here
     * would tell the patient to turn up at a slot nobody expects them at. The
     * offer card carries that appointment instead.
     */
    private const ACTIVE_STATUSES = ['pending', 'approved'];

    public function show(Request $request): Response
    {
        $patient = $this->resolvePatient($request);

        $upcoming = $patient->appointments()
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', Carbon::now())
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => $this->appointmentPayload($appointment))
            ->values();

        // Offers come first on the page: they are the only thing here the
        // patient must actually act on, and they expire.
        $offer = $patient->appointments()
            ->withOutstandingOffer()
            ->orderBy('proposed_scheduled_at')
            ->first();

        return Inertia::render('Patient/Home', [
            ...$this->patientProps($patient),
            'rescheduleOffer' => $offer === null ? null : [
                'id' => $offer->id,
                'original_scheduled_at' => $offer->scheduled_at?->format('Y-m-d H:i:s'),
                'proposed_scheduled_at' => $offer->proposed_scheduled_at->format('Y-m-d H:i:s'),
                'expires_at' => $offer->reschedule_offer_expires_at?->format('Y-m-d H:i:s'),
                'appointment_type' => $offer->appointment_type,
                'clinic_branch' => $offer->clinic_branch,
                'remark' => $offer->rejection_note,
            ],
            'upcomingAppointments' => $upcoming,
            'nextAppointment' => $upcoming->first(),
            'careNotes' => $this->careNotes($patient),
            'clinicTraffic' => $this->clinicTraffic(),
            'recentActivity' => $this->databaseNotifications($patient, 3)
                ->merge($this->legacyNotifications($patient, 3))
                ->sortByDesc('updated_at')
                ->take(3)
                ->values(),
            'status' => session('status'),
        ]);
    }

    /**
     * Polling counterpart to the `clinicTraffic` Inertia prop above, so the
     * patient's home page can refresh traffic status in place without a
     * reload. Identical query and shape — only the transport differs.
     */
    public function trafficStatus(Request $request): JsonResponse
    {
        return response()->json(['branches' => $this->clinicTraffic()]);
    }

    /**
     * The manually reported traffic status for every active branch,
     * read-only. A branch nobody has reported on yet shows as 'low' rather
     * than requiring the patient's own page view to create anything.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function clinicTraffic(): Collection
    {
        return Clinic::query()
            ->where('is_active', true)
            ->with('trafficStatus')
            ->orderBy('name')
            ->get()
            ->map(function (Clinic $branch): array {
                $status = $branch->trafficStatus?->status ?? ClinicTrafficStatus::STATUS_LOW;

                return [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'status' => $status,
                    'label' => ClinicTrafficStatus::labelFor($status),
                    'updatedAt' => $branch->trafficStatus?->updated_at,
                ];
            })
            ->values();
    }

    /**
     * Everything the clinic has told this patient to do at home, newest first.
     *
     * Two sources, because the clinic records aftercare in two places: what
     * was handed over at the counter (dispensing records) and what the
     * provider planned during the consultation (follow-up plan). Both are
     * free text authored by staff — this page displays it, it does not
     * interpret it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function careNotes(Student|Employee $patient): Collection
    {
        $isEmployee = $patient instanceof Employee;
        $key = $patient->getKey();

        $dispensed = DispensingRecord::query()
            ->when(
                $isEmployee,
                fn ($query) => $query->where('employee_number', $key),
                fn ($query) => $query->where('student_number', $key),
            )
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (DispensingRecord $record): array => [
                'id' => 'dispense-'.$record->id,
                'kind' => 'medication',
                'date' => $record->created_at?->toIso8601String(),
                'source' => $record->dispensed_by,
                'body' => $record->notes,
                'items' => collect($record->dispensed_items ?? [])
                    ->map(fn (array $item): array => [
                        'name' => $item['name'] ?? 'Item',
                        'quantity' => $item['quantity'] ?? null,
                        'unit' => $item['unit'] ?? null,
                    ])
                    ->values()
                    ->all(),
            ]);

        $followUps = $patient->appointments()
            ->whereNotNull('follow_up_plan')
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => 'follow-up-'.$appointment->id,
                'kind' => 'follow_up',
                'date' => $appointment->updated_at?->toIso8601String(),
                'source' => $appointment->clinic_branch,
                'body' => $this->flattenFollowUpPlan($appointment->follow_up_plan),
                'items' => [],
            ])
            // The column is a JSON cast, so an empty array survives the
            // whereNotNull above and would render as a blank card.
            ->filter(fn (array $note): bool => filled($note['body']));

        return $dispensed
            ->merge($followUps)
            ->filter(fn (array $note): bool => filled($note['body']) || filled($note['items']))
            ->sortByDesc('date')
            ->take(10)
            ->values();
    }

    /**
     * follow_up_plan is an array cast whose shape has changed over time, so
     * read it defensively: flatten whatever strings are in there rather than
     * assuming a key that may not exist on older rows.
     */
    private function flattenFollowUpPlan(mixed $plan): string
    {
        if (is_string($plan)) {
            return trim($plan);
        }

        if (! is_array($plan)) {
            return '';
        }

        return collect($plan)
            ->flatten()
            ->filter(fn ($value): bool => is_scalar($value) && filled((string) $value))
            ->map(fn ($value): string => trim((string) $value))
            ->implode(' — ');
    }
}

<?php

namespace App\Support;

use App\Models\StudentAppointment;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;

/**
 * Shared query logic for the clinic master schedule initial page load and its
 * polling snapshot endpoint, so both pay for the same round trips exactly once.
 */
class ClinicScheduleSnapshot
{
    private const APPOINTMENT_FIELDS = [
        'id',
        'full_name',
        'id_number',
        'scheduled_at',
        'appointment_type',
        'clinic_branch',
        'status',
        'rejection_note',
        'created_at',
        'rejected_by',
    ];

    /**
     * The rejection note, tolerating rows whose note was stored unencrypted
     * (older slot-closure rejects were written past the model's cast). One
     * unreadable row must not take the whole page down, so fall back to the
     * stored text.
     */
    private static function readRejectionNote(StudentAppointment $appointment): ?string
    {
        try {
            return $appointment->rejection_note;
        } catch (DecryptException) {
            return $appointment->getRawOriginal('rejection_note');
        }
    }

    /**
     * @param  string|null  $branch  Clinic branch to scope the snapshot to. Null (global-access
     *                                staff, or no toggle chosen) returns every branch.
     * @return array{summary: array<string, int>, pendingRequests: \Illuminate\Support\Collection, rejectedRequests: \Illuminate\Support\Collection, rescheduledRequests: \Illuminate\Support\Collection}
     */
    public static function build(?string $branch = null): array
    {
        $today = Carbon::today();

        // Upcoming covers the bookable days only (Monday to Friday): from today
        // through this week's Friday. On a weekend it looks at the coming
        // Monday to Friday, the same week the calendar shows.
        $weekStart = $today->isWeekend() ? $today->copy()->next(Carbon::MONDAY) : $today->copy();
        $weekEnd = $weekStart->copy()->startOfWeek(Carbon::MONDAY)->addDays(4)->endOfDay();

        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();

        $mapAppointment = fn (StudentAppointment $appointment): array => [
            'id' => $appointment->id,
            'full_name' => $appointment->full_name,
            'id_number' => $appointment->id_number,
            'scheduled_at' => optional($appointment->scheduled_at)?->toIso8601String(),
            'appointment_type' => $appointment->appointment_type,
            'clinic_branch' => $appointment->clinic_branch,
            'status' => $appointment->status,
            'rejection_note' => self::readRejectionNote($appointment),
            'created_at' => optional($appointment->created_at)?->toIso8601String(),
            // Staff-only. This snapshot feeds the clinic staff master schedule
            // and must never be reused for a patient-facing page.
            'rejected_by_name' => $appointment->status === 'rejected'
                ? $appointment->rejectedBy?->user?->name
                : null,
        ];

        $scopeToBranch = fn ($query) => $query->when($branch !== null, fn ($q) => $q->where('clinic_branch', $branch));

        $pendingRequests = StudentAppointment::query()
            ->where('status', 'pending')
            ->tap($scopeToBranch)
            // First-come, first-served: the patient who joined the queue first
            // (created_at) must stay first, regardless of which slot time
            // (scheduled_at) they picked.
            ->orderBy('created_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        $rejectedRequests = StudentAppointment::query()
            ->with('rejectedBy.user')
            ->where('status', 'rejected')
            // Rejected requests stay visible for the calendar month they were
            // rejected in; older ones remain in the database for history and
            // reporting but drop off this list when the month rolls over.
            ->whereBetween('updated_at', [$monthStart, $monthEnd->copy()->endOfDay()])
            ->tap($scopeToBranch)
            ->orderByDesc('updated_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        $rescheduledRequests = StudentAppointment::query()
            ->where('status', 'rescheduled')
            ->tap($scopeToBranch)
            ->orderByDesc('updated_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        $upcomingAppointments = StudentAppointment::query()
            ->whereBetween('scheduled_at', [$today->copy()->max($weekStart), $weekEnd])
            ->where('status', '!=', 'cancelled')
            ->tap($scopeToBranch)
            ->count();

        $approvedRequests = StudentAppointment::query()
            ->where('status', 'approved')
            ->whereBetween('scheduled_at', [$monthStart, $monthEnd->copy()->endOfDay()])
            ->tap($scopeToBranch)
            ->count();

        $summary = [
            'pendingRequests' => $pendingRequests->count(),
            'upcomingAppointments' => $upcomingAppointments,
            'rejectedRequests' => $rejectedRequests->count(),
            'approvedRequests' => $approvedRequests,
        ];

        return [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'rescheduledRequests' => $rescheduledRequests,
        ];
    }
}

<?php

namespace App\Support;

use App\Models\StudentAppointment;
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
    ];

    /**
     * @param  string|null  $branch  Clinic branch to scope the snapshot to. Null (global-access
     *                                staff, or no toggle chosen) returns every branch.
     * @return array{summary: array<string, int>, pendingRequests: \Illuminate\Support\Collection, rejectedRequests: \Illuminate\Support\Collection, rescheduledRequests: \Illuminate\Support\Collection}
     */
    public static function build(?string $branch = null): array
    {
        $today = Carbon::today();
        $weekEnd = (clone $today)->addDays(7)->endOfDay();

        $mapAppointment = fn (StudentAppointment $appointment): array => [
            'id' => $appointment->id,
            'full_name' => $appointment->full_name,
            'id_number' => $appointment->id_number,
            'scheduled_at' => optional($appointment->scheduled_at)?->toIso8601String(),
            'appointment_type' => $appointment->appointment_type,
            'clinic_branch' => $appointment->clinic_branch,
            'status' => $appointment->status,
            'rejection_note' => $appointment->rejection_note,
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
            ->where('status', 'rejected')
            // Rejected requests only stay visible for the day they were
            // rejected on; older ones remain in the database for history and
            // reporting but drop off this list once the date rolls over.
            ->whereDate('updated_at', $today)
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
            ->whereBetween('scheduled_at', [$today, $weekEnd])
            ->where('status', '!=', 'cancelled')
            ->tap($scopeToBranch)
            ->count();

        $approvedRequests = StudentAppointment::query()
            ->where('status', 'approved')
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

<?php

namespace App\Support;

use App\Models\StudentAppointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
     * @return array{summary: array<string, int>, pendingRequests: \Illuminate\Support\Collection, rejectedRequests: \Illuminate\Support\Collection, rescheduledRequests: \Illuminate\Support\Collection}
     */
    public static function build(): array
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

        $pendingRequests = StudentAppointment::query()
            ->where('status', 'pending')
            ->orderBy('scheduled_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        $rejectedRequests = StudentAppointment::query()
            ->where('status', 'rejected')
            ->orderByDesc('updated_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        $rescheduledRequests = StudentAppointment::query()
            ->where('status', 'rescheduled')
            ->orderByDesc('updated_at')
            ->get(self::APPOINTMENT_FIELDS)
            ->map($mapAppointment)
            ->values();

        // Single round trip for both counts instead of two separate queries against
        // different tables.
        $counts = DB::selectOne(
            'select
                (select count(*) from student_appointments where scheduled_at between ? and ? and status != ?) as upcoming_appointments,
                (select count(*) from student_appointments where status = ?) as approved_requests',
            [$today, $weekEnd, 'cancelled', 'approved']
        );

        $summary = [
            'pendingRequests' => $pendingRequests->count(),
            'upcomingAppointments' => (int) $counts->upcoming_appointments,
            'rejectedRequests' => $rejectedRequests->count(),
            'approvedRequests' => (int) $counts->approved_requests,
        ];

        return [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'rescheduledRequests' => $rescheduledRequests,
        ];
    }
}

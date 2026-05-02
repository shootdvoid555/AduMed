<?php

namespace App\Http\Controllers;

use App\Models\ClinicStaff;
use App\Models\StudentAppointment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffClinicMasterScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $today = Carbon::today();
        $weekEnd = (clone $today)->addDays(7)->endOfDay();

        $pendingRequests = StudentAppointment::query()
            ->where('status', 'pending')
            ->orderBy('scheduled_at')
            ->get([
                'id',
                'full_name',
                'id_number',
                'scheduled_at',
                'appointment_type',
                'clinic_branch',
                'status',
                'rejection_note',
            ])
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => $appointment->id,
                'full_name' => $appointment->full_name,
                'id_number' => $appointment->id_number,
                'scheduled_at' => optional($appointment->scheduled_at)?->toIso8601String(),
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'rejection_note' => $appointment->rejection_note,
            ])
            ->values();

        $rejectedRequests = StudentAppointment::query()
            ->where('status', 'rejected')
            ->orderByDesc('updated_at')
            ->get([
                'id',
                'full_name',
                'id_number',
                'scheduled_at',
                'appointment_type',
                'clinic_branch',
                'status',
                'rejection_note',
            ])
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => $appointment->id,
                'full_name' => $appointment->full_name,
                'id_number' => $appointment->id_number,
                'scheduled_at' => optional($appointment->scheduled_at)?->toIso8601String(),
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'rejection_note' => $appointment->rejection_note,
            ])
            ->values();

        $summary = [
            'pendingRequests' => $pendingRequests->count(),
            'upcomingAppointments' => StudentAppointment::query()
                ->whereBetween('scheduled_at', [$today, $weekEnd])
                ->where('status', '!=', 'cancelled')
                ->count(),
            'rejectedRequests' => $rejectedRequests->count(),
            'activeStaff' => ClinicStaff::query()
                ->whereRaw('is_active IS TRUE')
                ->count(),
        ];

        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        return Inertia::render('ClinicStaff/ClinicMasterSchedule', [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'currentStaff' => [
                'name' => $user?->name,
                'position' => $staff?->position,
                'employee_id' => $staff?->employee_id,
            ],
        ]);
    }
}

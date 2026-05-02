<?php

namespace App\Http\Controllers;

use App\Models\ClinicStaff;
use App\Models\StudentAppointment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffDashboardController extends Controller
{
    /**
     * Display the clinic staff dashboard.
     */
    public function __invoke(Request $request): Response
    {
        $today = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();

        $appointmentScope = StudentAppointment::query();

        $todayAppointments = (clone $appointmentScope)
            ->whereBetween('scheduled_at', [$today, $todayEnd])
            ->where('status', '!=', 'cancelled')
            ->count();

        $pendingAppointments = (clone $appointmentScope)
            ->where('status', 'pending')
            ->count();

        $activeStaffCount = ClinicStaff::query()
            ->whereRaw('is_active IS TRUE')
            ->count();

        $upcomingWeekAppointments = (clone $appointmentScope)
            ->whereBetween('scheduled_at', [$today, Carbon::today()->addDays(7)->endOfDay()])
            ->where('status', '!=', 'cancelled')
            ->count();

        $nextAppointments = (clone $appointmentScope)
            ->where('scheduled_at', '>=', now())
            ->where('status', '!=', 'cancelled')
            ->orderBy('scheduled_at')
            ->limit(6)
            ->get(['id', 'full_name', 'id_number', 'scheduled_at', 'appointment_type', 'clinic_branch', 'status'])
            ->map(function (StudentAppointment $appointment): array {
                return [
                    'id' => $appointment->id,
                    'full_name' => $appointment->full_name,
                    'id_number' => $appointment->id_number,
                    'scheduled_at' => optional($appointment->scheduled_at)?->toIso8601String(),
                    'appointment_type' => $appointment->appointment_type,
                    'clinic_branch' => $appointment->clinic_branch,
                    'status' => $appointment->status,
                ];
            })
            ->values();

        $appointmentsByBranch = (clone $appointmentScope)
            ->where('scheduled_at', '>=', Carbon::today()->subDays(30))
            ->where('status', '!=', 'cancelled')
            ->selectRaw("COALESCE(NULLIF(clinic_branch, ''), 'Unassigned') as label, COUNT(*) as total")
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'label' => (string) $row->label,
                'total' => (int) $row->total,
            ])
            ->values();

        $appointmentsByType = (clone $appointmentScope)
            ->where('scheduled_at', '>=', Carbon::today()->subDays(30))
            ->where('status', '!=', 'cancelled')
            ->selectRaw("COALESCE(NULLIF(appointment_type, ''), 'General') as label, COUNT(*) as total")
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'label' => (string) $row->label,
                'total' => (int) $row->total,
            ])
            ->values();

        $dailyTrend = collect(range(6, 0))
            ->map(function (int $offset) use ($appointmentScope, $today): array {
                $dayStart = (clone $today)->subDays($offset)->startOfDay();
                $dayEnd = (clone $today)->subDays($offset)->endOfDay();

                $count = (clone $appointmentScope)
                    ->whereBetween('scheduled_at', [$dayStart, $dayEnd])
                    ->where('status', '!=', 'cancelled')
                    ->count();

                return [
                    'label' => $dayStart->format('D'),
                    'total' => $count,
                ];
            })
            ->values();

        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        return Inertia::render('ClinicStaff/Dashboard', [
            'summary' => [
                'todayAppointments' => $todayAppointments,
                'pendingAppointments' => $pendingAppointments,
                'activeStaffCount' => $activeStaffCount,
                'upcomingWeekAppointments' => $upcomingWeekAppointments,
            ],
            'charts' => [
                'dailyTrend' => $dailyTrend,
                'appointmentsByBranch' => $appointmentsByBranch,
                'appointmentsByType' => $appointmentsByType,
            ],
            'nextAppointments' => $nextAppointments,
            'currentStaff' => [
                'name' => $user?->name,
                'position' => $staff?->position,
                'employee_id' => $staff?->employee_id,
            ],
        ]);
    }
}

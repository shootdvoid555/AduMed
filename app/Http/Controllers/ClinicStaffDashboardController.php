<?php

namespace App\Http\Controllers;

use App\Models\ClinicStaff;
use App\Models\PatientMedicalInfo;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffDashboardController extends Controller
{
    /**
     * Display the clinic staff dashboard with outbreak analytics.
     */
    public function __invoke(Request $request, OutbreakAnalyticsService $outbreakService): Response
    {
        // Get outbreak analytics data
        $outbreakSummary = $outbreakService->getOutbreakSummary();

        // Get recent medical cases (last 7 days)
        $recentCases = PatientMedicalInfo::with('student')
            ->whereRaw('is_outbreak_case = true')
            ->whereBetween('onset_date', [now()->subDays(7), now()])
            ->orderByDesc('onset_date')
            ->limit(6)
            ->get()
            ->map(function (PatientMedicalInfo $case): array {
                return [
                    'id' => $case->id,
                    'student_name' => $case->student?->name ?? 'Unknown',
                    'student_number' => $case->student?->student_number ?? 'Unknown',
                    'medical_condition' => $case->medical_condition,
                    'severity_level' => $case->severity_level,
                    'college' => $case->college,
                    'department' => $case->department,
                    'onset_date' => optional($case->onset_date)?->toIso8601String(),
                ];
            });

        // Get medical conditions distribution
        $conditionsByType = $outbreakService->getMedicalConditionsDistribution();

        // Get severity levels distribution
        $severityDistribution = $outbreakService->getSeverityDistribution();

        // Get daily case trend for the last 7 days — single GROUP BY query instead of 7 separate counts
        $weekStart = now()->subDays(6)->startOfDay();
        $countsByDate = PatientMedicalInfo::whereRaw('is_outbreak_case = true')
            ->whereBetween('onset_date', [$weekStart, now()->endOfDay()])
            ->selectRaw('DATE(onset_date) as day, COUNT(*) as total')
            ->groupByRaw('DATE(onset_date)')
            ->pluck('total', 'day');

        $dailyTrend = collect(range(6, 0))
            ->map(function (int $offset) use ($countsByDate): array {
                $day = now()->subDays($offset)->startOfDay();
                return [
                    'label' => $day->format('D'),
                    'total' => (int) ($countsByDate[$day->toDateString()] ?? 0),
                ];
            })
            ->values();

        // Get active staff count
        $activeStaffCount = ClinicStaff::whereRaw('is_active IS TRUE')->count();

        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        return Inertia::render('ClinicStaff/Dashboard', [
            'summary' => [
                'totalCases7d' => $outbreakSummary['total_cases_7d'],
                'activeOutbreaks' => $outbreakSummary['active_outbreaks'],
                'highestRiskArea' => $outbreakSummary['highest_risk_area'],
                'activeStaffCount' => $activeStaffCount,
            ],
            'charts' => [
                'dailyTrend' => $dailyTrend,
                'conditionsByType' => $conditionsByType,
                'severityDistribution' => $severityDistribution,
                'attackRates' => $outbreakSummary['attack_rates'],
            ],
            'recentCases' => $recentCases,
            'currentStaff' => [
                'name' => $user?->name,
                'position' => $staff?->position,
                'employee_id' => $staff?->employee_id,
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\ClinicStaff;
use App\Services\OutbreakAnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffDashboardController extends Controller
{
    /**
     * Display the clinic staff dashboard with outbreak analytics.
     */
    public function __invoke(OutbreakAnalyticsService $outbreakService): Response
    {
        // Get outbreak analytics data
        $outbreakSummary = $outbreakService->getOutbreakSummary();

        // Real case counts per affiliation, sourced from completed clinic visits
        $casesByAffiliation = $outbreakService->getCasesByAffiliation();

        // Daily, per-condition case trend for the epidemic curve
        $epidemicCurve = $outbreakService->getConditionTrend();

        // Active staff = staff currently logged in (heartbeat within the last 5 minutes)
        $activeStaffCount = ClinicStaff::where('last_seen_at', '>=', now()->subMinutes(5))->count();

        return Inertia::render('ClinicStaff/Dashboard', [
            'summary' => [
                'totalCases7d' => $outbreakSummary['total_cases_7d'],
                'activeOutbreaks' => $outbreakSummary['active_outbreaks'],
                'highestRiskArea' => $outbreakSummary['highest_risk_area'],
                'activeStaffCount' => $activeStaffCount,
            ],
            'casesByAffiliation' => $casesByAffiliation,
            'epidemicCurve' => $epidemicCurve,
        ]);
    }
}

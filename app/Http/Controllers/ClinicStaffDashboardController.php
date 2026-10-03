<?php

namespace App\Http\Controllers;

use App\Models\ClinicStaff;
use App\Services\OutbreakAnalyticsService;
use App\Services\OutbreakDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffDashboardController extends Controller
{
    /**
     * Display the clinic staff dashboard with outbreak analytics.
     */
    public function __invoke(OutbreakAnalyticsService $outbreakService, OutbreakDetectionService $detectionService): Response
    {
        // The overview dashboard is always university-wide: every role (SuperAdmin,
        // Director, Nurse, Physician, Dentist) sees the exact same stat cards and
        // trend data, regardless of which branch they're staffed to.
        $staff = auth()->user()?->clinicStaff;

        $outbreakSummary = $outbreakService->getOutbreakSummary(branch: null);

        $casesByAffiliation = $outbreakService->getCasesByAffiliation(branch: null);

        $epidemicCurve = $outbreakService->getConditionTrend();

        $activeStaffCount = ClinicStaff::forBranch(null)
            ->where('last_seen_at', '>=', now()->subMinutes(5))
            ->count();

        // Statistical anomaly alerts (CDC EARS C1/C2), always university-wide
        // across every branch so a Nurse and a Director see the same cluster
        // alerts, regardless of which branch is logged in.
        $anomalies = $detectionService->detectAnomalies();

        return Inertia::render('ClinicStaff/Dashboard', [
            'summary' => [
                'totalCases7d' => $outbreakSummary['total_cases_7d'],
                'activeOutbreaks' => $outbreakSummary['active_outbreaks'],
                'highestRiskArea' => $outbreakSummary['highest_risk_area'],
                'activeStaffCount' => $activeStaffCount,
            ],
            'casesByAffiliation' => $casesByAffiliation,
            'anomalies' => $anomalies,
            'epidemicCurve' => $epidemicCurve,
            // Informational only — the dashboard data itself is always global.
            'clinicBranch' => $staff?->clinic_branch,
        ]);
    }

    /**
     * Re-fetch the epidemic curve. The dashboard is always university-wide, so this
     * ignores any branch the frontend might pass and always returns the global curve.
     */
    public function epidemicCurve(Request $request, OutbreakAnalyticsService $outbreakService): JsonResponse
    {
        return response()->json($outbreakService->getConditionTrend(branch: null));
    }
}

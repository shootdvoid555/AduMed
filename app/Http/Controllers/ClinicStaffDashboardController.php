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
        // Global-access staff (SuperAdmin, Director) have clinic_branch = null and
        // see aggregated data across all branches; everyone else is scoped to theirs.
        $staff = auth()->user()?->clinicStaff;
        $branch = $staff?->clinic_branch;

        // Get outbreak analytics data, scoped to the staff member's branch
        $outbreakSummary = $outbreakService->getOutbreakSummary(branch: $branch);

        // Real case counts per affiliation, sourced from completed clinic visits — strictly
        // scoped to the staff member's branch (or all branches for global-access staff)
        $casesByAffiliation = $outbreakService->getCasesByAffiliation(branch: $branch);

        // Daily, per-condition case trend for the epidemic curve. Kept global by default so the
        // curve always shows the full picture; the frontend can re-request scoped to a branch.
        $epidemicCurve = $outbreakService->getConditionTrend();

        // Active staff = staff currently logged in (heartbeat within the last 5 minutes),
        // scoped to the same branch as the stat cards above.
        $activeStaffCount = ClinicStaff::forBranch($branch)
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
            // Lets the frontend default the epidemic-curve branch toggle to the staff
            // member's own branch, while still offering "All Branches" (null) as an option.
            'clinicBranch' => $branch,
        ]);
    }

    /**
     * Re-fetch the epidemic curve scoped to a branch the frontend toggled to.
     * Pass no `branch` (or an empty value) to go back to the global view.
     */
    public function epidemicCurve(Request $request, OutbreakAnalyticsService $outbreakService): JsonResponse
    {
        $branch = $request->string('branch')->trim()->value() ?: null;

        return response()->json($outbreakService->getConditionTrend(branch: $branch));
    }
}

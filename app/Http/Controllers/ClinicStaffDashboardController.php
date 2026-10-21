<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Models\ClinicFootTrafficCounter;
use App\Models\ClinicStaff;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffDashboardController extends Controller
{
    /**
     * Display the clinic staff dashboard with outbreak analytics.
     *
     * Every figure comes from AnalyticsQueryService, so a tile, a chart point
     * and the drill-through list behind it are computed by the same code.
     */
    public function __invoke(Request $request, AnalyticsQueryService $analytics): Response
    {
        // The overview dashboard is always university-wide: every role (SuperAdmin,
        // Director, Nurse, Physician, Dentist) sees the exact same stat cards and
        // trend data, regardless of which branch they're staffed to.
        $staff = auth()->user()?->clinicStaff;

        $filters = AnalyticsFilters::fromRequest($request);
        [$start, $end] = $filters->window();

        $activeStaffCount = ClinicStaff::forBranch(null)
            ->where('last_seen_at', '>=', now()->subMinutes(5))
            ->count();

        $units = $analytics->casesByAffiliation($filters);
        $clusters = $analytics->clusters($filters);
        $curve = $analytics->epidemicCurve($filters);

        // Branch-scoped staff only ever see/edit their own branch; global
        // staff (and anyone without a clinic_staff row) see every active
        // branch read-only.
        $footTraffic = Clinic::query()
            ->where('is_active', true)
            ->when(
                $staff && ! $staff->isGlobal(),
                fn ($query) => $query->where('id', $staff->clinic_id),
            )
            ->with('footTrafficCounter')
            ->orderBy('name')
            ->get()
            ->map(fn (Clinic $branch): array => [
                'clinicId' => $branch->id,
                'branchName' => $branch->name,
                'count' => $branch->footTrafficCounter?->current_count ?? 0,
                'level' => ClinicFootTrafficCounter::levelFor($branch->footTrafficCounter?->current_count ?? 0),
                'updatedAt' => $branch->footTrafficCounter?->updated_at,
                'canEdit' => $staff !== null && ! $staff->isGlobal() && $staff->clinic_id === $branch->id,
            ])
            ->values();

        return Inertia::render('ClinicStaff/Dashboard', [
            'summary' => [
                'activeStaffCount' => $activeStaffCount,
            ],
            'tiles' => [
                'consultationsToday' => $analytics->consultationsToday($filters),
                'cases' => $analytics->casesInWindow($filters),
                'activeOutbreaks' => $clusters->where('status', 'Outbreak')->count(),
                'attackRate' => $analytics->attackRateAlert($filters, $units),
            ],
            'epidemicCurve' => $curve,
            'casesByAffiliation' => $units->values(),
            'clusters' => $clusters,
            'filters' => $filters->toQuery(),
            'options' => $analytics->filterOptions(),
            'window' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'days' => $filters->days,
                'shift' => $filters->shift,
                'label' => $filters->rangeLabel(),
                'today' => now()->toDateString(),
            ],
            'provenance' => $analytics->provenance() + ['population_source' => AnalyticsRefreshService::POPULATION_SOURCE],
            'attackRateThreshold' => app(OutbreakAnalyticsService::class)->attackRateThreshold(),
            // Informational only — the dashboard data itself is always global.
            'clinicBranch' => $staff?->clinic_branch,
            'footTraffic' => $footTraffic,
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

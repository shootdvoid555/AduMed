<?php

namespace App\Services;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OutbreakAnalyticsService
{
    public const CACHE_KEY_SUMMARY = 'outbreak_analytics:summary';

    public const CACHE_KEY_ATTACK_RATES = 'outbreak_analytics:attack_rates';

    public const CACHE_KEY_CONDITIONS = 'outbreak_analytics:conditions';

    public const CACHE_KEY_SEVERITY = 'outbreak_analytics:severity';

    public const CACHE_TTL_MINUTES = 30;

    /**
     * Attack rate percentage at or above which an area is flagged as an active outbreak.
     */
    public const ATTACK_RATE_THRESHOLD = 5.0;

    /**
     * Calculate attack rate per college/department.
     * Formula: Attack Rate (%) = (Number of New Cases / Total Population at Risk) * 100
     */
    public function calculateAttackRates(): Collection
    {
        // Get all colleges/departments with their population (count of enrolled students) in 1 query
        $colleges = Student::select('college', 'department', DB::raw('COUNT(*) as total_population'))
            ->where('is_enrolled', true)
            ->whereNotNull('college')
            ->groupBy('college', 'department')
            ->get();

        $sevenDaysAgo = now()->subDays(7)->startOfDay();
        $now = now();

        // Aggregate 7-day outbreak cases by college & department in 1 query to avoid N+1 queries
        $caseCounts = PatientMedicalInfo::where('is_outbreak_case', true)
            ->whereBetween('onset_date', [$sevenDaysAgo, $now])
            ->whereNotNull('college')
            ->select('college', 'department', DB::raw('COUNT(*) as total'))
            ->groupBy('college', 'department')
            ->get()
            ->keyBy(fn ($item): string => "{$item->college}|{$item->department}");

        return $colleges->map(function ($college) use ($caseCounts) {
            $key = "{$college->college}|{$college->department}";
            $newCases = (int) ($caseCounts->get($key)?->total ?? 0);

            $populationAtRisk = $college->total_population ?: 1; // Avoid division by zero
            $attackRate = ($newCases / $populationAtRisk) * 100;

            return [
                'college' => $college->college,
                'department' => $college->department,
                'new_cases' => $newCases,
                'population_at_risk' => $populationAtRisk,
                'attack_rate' => round($attackRate, 2),
                'is_outbreak' => $attackRate >= self::ATTACK_RATE_THRESHOLD,
            ];
        })->sortByDesc('attack_rate');
    }

    /**
     * Get outbreak summary statistics.
     *
     * @param  Collection<int, array<string, mixed>>|null  $attackRates  Pre-computed rates to avoid recomputation
     */
    public function getOutbreakSummary(?Collection $attackRates = null): array
    {
        $attackRates ??= $this->calculateAttackRates();

        $activeOutbreaks = $attackRates->where('is_outbreak', true)->count();
        $totalCases = $attackRates->sum('new_cases');
        $highestRiskArea = $attackRates->first();

        return [
            'active_outbreaks' => $activeOutbreaks,
            'total_cases_7d' => $totalCases,
            'highest_risk_area' => $highestRiskArea ? [
                'college' => $highestRiskArea['college'],
                'department' => $highestRiskArea['department'],
                'attack_rate' => $highestRiskArea['attack_rate'],
            ] : null,
            'attack_rates' => $attackRates->take(5)->values(), // Top 5 risk areas
        ];
    }

    /**
     * Get medical conditions distribution.
     */
    public function getMedicalConditionsDistribution(): Collection
    {
        return PatientMedicalInfo::select('medical_condition', DB::raw('COUNT(*) as count'))
            ->whereNotNull('medical_condition')
            ->where('is_outbreak_case', true)
            ->groupBy('medical_condition')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($item) => [
                'label' => $item->medical_condition,
                'total' => $item->count,
            ]);
    }

    /**
     * Get severity levels distribution.
     */
    public function getSeverityDistribution(): Collection
    {
        return PatientMedicalInfo::select('severity_level', DB::raw('COUNT(*) as count'))
            ->where('is_outbreak_case', true)
            ->groupBy('severity_level')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($item) => [
                'label' => ucfirst($item->severity_level),
                'total' => $item->count,
            ]);
    }

    /**
     * Compute and store all outbreak analytics into cache.
     *
     * @return array<string, mixed>
     */
    public function refreshOutbreakCache(): array
    {
        $attackRates = $this->calculateAttackRates();
        $summary = $this->getOutbreakSummary($attackRates);
        $conditions = $this->getMedicalConditionsDistribution();
        $severity = $this->getSeverityDistribution();

        $ttl = now()->addMinutes(self::CACHE_TTL_MINUTES);

        Cache::put(self::CACHE_KEY_ATTACK_RATES, $attackRates, $ttl);
        Cache::put(self::CACHE_KEY_SUMMARY, $summary, $ttl);
        Cache::put(self::CACHE_KEY_CONDITIONS, $conditions, $ttl);
        Cache::put(self::CACHE_KEY_SEVERITY, $severity, $ttl);

        return [
            'summary' => $summary,
            'attack_rates' => $attackRates,
            'conditions' => $conditions,
            'severity' => $severity,
            'computed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Get cached outbreak summary with automatic fallback calculation.
     *
     * @return array<string, mixed>
     */
    public function getCachedOutbreakSummary(): array
    {
        return Cache::remember(self::CACHE_KEY_SUMMARY, now()->addMinutes(self::CACHE_TTL_MINUTES), function () {
            return $this->getOutbreakSummary();
        });
    }

    /**
     * Get cached medical conditions distribution.
     */
    public function getCachedConditionsDistribution(): Collection
    {
        return Cache::remember(self::CACHE_KEY_CONDITIONS, now()->addMinutes(self::CACHE_TTL_MINUTES), function () {
            return $this->getMedicalConditionsDistribution();
        });
    }

    /**
     * Get cached severity distribution.
     */
    public function getCachedSeverityDistribution(): Collection
    {
        return Cache::remember(self::CACHE_KEY_SEVERITY, now()->addMinutes(self::CACHE_TTL_MINUTES), function () {
            return $this->getSeverityDistribution();
        });
    }
}

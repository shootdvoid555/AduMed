<?php

namespace App\Services;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutbreakAnalyticsService
{
    /**
     * Calculate attack rate per college/department.
     * Formula: Attack Rate (%) = (Number of New Cases / Total Population at Risk) * 100
     */
    public function calculateAttackRates(): Collection
    {
        // Get all colleges/departments with their population (count of enrolled students)
        $colleges = Student::select('college', 'department', DB::raw('COUNT(*) as total_population'))
            ->where('is_enrolled', true)
            ->whereNotNull('college')
            ->groupBy('college', 'department')
            ->get();

        return $colleges->map(function ($college) {
            // Count new cases in the last 7 days for this college/department
            $newCases = PatientMedicalInfo::where('college', $college->college)
                ->where('department', $college->department)
                ->whereRaw('is_outbreak_case = true')
                ->whereBetween('onset_date', [now()->subDays(7), now()])
                ->count();

            $populationAtRisk = $college->total_population ?: 1; // Avoid division by zero
            $attackRate = ($newCases / $populationAtRisk) * 100;

            return [
                'college' => $college->college,
                'department' => $college->department,
                'new_cases' => $newCases,
                'population_at_risk' => $populationAtRisk,
                'attack_rate' => round($attackRate, 2),
                'is_outbreak' => $attackRate >= 5.0, // Threshold for outbreak declaration
            ];
        })->sortByDesc('attack_rate');
    }

    /**
     * Get outbreak summary statistics.
     */
    public function getOutbreakSummary(): array
    {
        $attackRates = $this->calculateAttackRates();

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
            ->whereRaw('is_outbreak_case = true')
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
            ->whereRaw('is_outbreak_case = true')
            ->groupBy('severity_level')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($item) => [
                'label' => ucfirst($item->severity_level),
                'total' => $item->count,
            ]);
    }
}
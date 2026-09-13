<?php

namespace App\Services;

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\StudentAppointment;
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
     * Calculate attack rate per college/program.
     * Formula: Attack Rate (%) = (Number of New Cases / Total Population at Risk) * 100
     */
    public function calculateAttackRates(): Collection
    {
        // Get all colleges/programs with their population (count of enrolled students) in 1 query
        $colleges = Student::select('college', 'program', DB::raw('COUNT(*) as total_population'))
            ->where('is_enrolled', true)
            ->whereNotNull('college')
            ->groupBy('college', 'program')
            ->get();

        $sevenDaysAgo = now()->subDays(7)->startOfDay();
        $now = now();

        // Aggregate 7-day *actual* completed-visit cases by college & program in 1 query
        // to avoid N+1 queries. Sourced from completed appointments rather than
        // PatientMedicalInfo, since that table only ever holds an empty stub row
        // created at account-registration time, not real clinic visits.
        $caseCounts = StudentAppointment::query()
            ->join('students', 'students.student_number', '=', 'student_appointments.student_number')
            ->where('student_appointments.status', 'completed')
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$sevenDaysAgo, $now]
            )
            ->whereNotNull('students.college')
            ->select('students.college as college', 'students.program as program', DB::raw('COUNT(*) as total'))
            ->groupBy('students.college', 'students.program')
            ->get()
            ->keyBy(fn ($item): string => "{$item->college}|{$item->program}");

        return $colleges->map(function ($college) use ($caseCounts) {
            $key = "{$college->college}|{$college->program}";
            $newCases = (int) ($caseCounts->get($key)?->total ?? 0);

            $populationAtRisk = $college->total_population ?: 1; // Avoid division by zero
            $attackRate = ($newCases / $populationAtRisk) * 100;

            return [
                'college' => $college->college,
                'program' => $college->program,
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
                'program' => $highestRiskArea['program'],
                'attack_rate' => $highestRiskArea['attack_rate'],
            ] : null,
            'attack_rates' => $attackRates->take(5)->values(), // Top 5 risk areas
        ];
    }

    /**
     * Get every affiliation (student college/program, or employee department)
     * with at least one real completed-visit case in the window. Unlike
     * calculateAttackRates(), this covers employees too and isn't capped to
     * top 5 — the "Cases by Affiliation" card scrolls through the full list.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getCasesByAffiliation(int $days = 7): Collection
    {
        $since = now()->subDays($days)->startOfDay();
        $now = now();

        $studentCases = StudentAppointment::query()
            ->join('students', 'students.student_number', '=', 'student_appointments.student_number')
            ->where('student_appointments.status', 'completed')
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->whereNotNull('students.college')
            ->select('students.college as college', 'students.program as program', DB::raw('COUNT(*) as case_count'))
            ->groupBy('students.college', 'students.program')
            ->get()
            ->map(fn ($row) => [
                'college' => $row->college,
                'program' => $row->program,
                'department' => null,
                'case_count' => (int) $row->case_count,
            ]);

        $employeeCases = StudentAppointment::query()
            ->join('employees', 'employees.employee_number', '=', 'student_appointments.employee_number')
            ->where('student_appointments.status', 'completed')
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->whereNotNull('employees.department')
            ->select('employees.department as department', DB::raw('COUNT(*) as case_count'))
            ->groupBy('employees.department')
            ->get()
            ->map(fn ($row) => [
                'college' => null,
                'program' => null,
                'department' => $row->department,
                'case_count' => (int) $row->case_count,
            ]);

        return $studentCases->concat($employeeCases)->sortByDesc('case_count')->values();
    }

    /**
     * Build a daily, per-condition case trend from completed appointments for
     * the epidemic curve. Conditions are grouped by chief_complaint text; only
     * the most frequent ones in the window are broken out individually, the
     * rest are bucketed as "Other".
     *
     * @return array{conditions: array<int, string>, series: array<int, array{date: string, counts: array<string, int>}>}
     */
    public function getConditionTrend(int $days = 90, int $topConditions = 5): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $now = now();

        $cases = StudentAppointment::query()
            ->where('status', 'completed')
            ->whereRaw(
                'COALESCE(appointment_date, scheduled_at, created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->select(
                DB::raw('COALESCE(chief_complaint, \'General Consultation\') as condition_label'),
                DB::raw('DATE(COALESCE(appointment_date, scheduled_at, created_at)) as day')
            )
            ->get();

        $topLabels = $cases
            ->countBy('condition_label')
            ->sortDesc()
            ->take($topConditions)
            ->keys()
            ->values();

        $hasOther = $cases->pluck('condition_label')->unique()->count() > $topLabels->count();
        $conditions = $hasOther ? $topLabels->push('Other')->values() : $topLabels;

        $casesByDay = $cases->groupBy('day');

        $series = collect(range($days - 1, 0))
            ->map(function (int $offset) use ($casesByDay, $topLabels): array {
                $day = now()->subDays($offset)->startOfDay();
                $dayKey = $day->toDateString();
                $dayCases = $casesByDay->get($dayKey, collect());

                $counts = $topLabels->mapWithKeys(fn ($label) => [
                    $label => $dayCases->where('condition_label', $label)->count(),
                ])->all();

                $otherCount = $dayCases->whereNotIn('condition_label', $topLabels)->count();
                if ($otherCount > 0) {
                    $counts['Other'] = $otherCount;
                }

                return ['date' => $dayKey, 'counts' => $counts];
            })
            ->values()
            ->all();

        return [
            'conditions' => $conditions->all(),
            'series' => $series,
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

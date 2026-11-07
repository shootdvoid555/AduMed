<?php

namespace App\Services;

use App\Models\PatientMedicalInfo;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OutbreakAnalyticsService
{
    public const CACHE_KEY_SUMMARY = 'outbreak_analytics:summary';

    public const CACHE_KEY_ATTACK_RATES = 'outbreak_analytics:attack_rates';

    public const CACHE_KEY_CONDITIONS = 'outbreak_analytics:conditions';

    public const CACHE_KEY_SEVERITY = 'outbreak_analytics:severity';

    public const CACHE_TTL_MINUTES = 30;

    /**
     * Fallback attack rate percentage at or above which an area is flagged as
     * an active outbreak, used only if the "outbreak_attack_rate_threshold"
     * setting hasn't been set. Directors can edit the live value from System
     * Settings — see attackRateThreshold().
     */
    public const ATTACK_RATE_THRESHOLD = 0.5;

    public function attackRateThreshold(): float
    {
        return (float) Setting::get('outbreak_attack_rate_threshold', self::ATTACK_RATE_THRESHOLD);
    }

    /**
     * Calculate attack rate per college/department.
     * Formula: Attack Rate (%) = (Number of New Cases / Total Population at Risk) * 100
     *
     * @param  string|null  $branch  Clinic branch to scope cases to (e.g. "SV", "ST", "CS").
     *                                Null means global — no branch filter (used for global-access staff).
     */
    public function calculateAttackRates(?string $branch = null): Collection
    {
        $threshold = $this->attackRateThreshold();

        // Get all colleges/departments with their population (count of enrolled students) in 1 query
        $colleges = Student::query()
            ->join('colleges', 'colleges.id', '=', 'students.college_id')
            ->select('colleges.name as college', 'students.department as department', DB::raw('COUNT(*) as total_population'))
            ->where('students.is_enrolled', true)
            ->groupBy('colleges.name', 'students.department')
            ->get();

        $sevenDaysAgo = now()->subDays(7)->startOfDay();
        $now = now();

        // Aggregate 7-day *actual* completed-visit cases by college & department in 1 query
        // to avoid N+1 queries. Sourced from completed appointments rather than
        // PatientMedicalInfo, since that table only ever holds an empty stub row
        // created at account-registration time, not real clinic visits.
        $caseCounts = StudentAppointment::query()
            ->join('students', 'students.student_number', '=', 'student_appointments.student_number')
            ->where('student_appointments.status', 'completed')
            ->when($branch !== null, fn ($query) => $query->where('student_appointments.clinic_branch', $branch))
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$sevenDaysAgo, $now]
            )
            ->join('colleges', 'colleges.id', '=', 'students.college_id')
            ->select('colleges.name as college', 'students.department as department', DB::raw('COUNT(DISTINCT student_appointments.student_number) as total'))
            ->groupBy('colleges.name', 'students.department')
            ->get()
            ->keyBy(fn ($item): string => "{$item->college}|{$item->department}");

        return $colleges->map(function ($college) use ($caseCounts, $threshold) {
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
                'is_outbreak' => $attackRate >= $threshold,
            ];
        })->sortByDesc('attack_rate');
    }

    /**
     * Get outbreak summary statistics.
     *
     * @param  Collection<int, array<string, mixed>>|null  $attackRates  Pre-computed rates to avoid recomputation
     * @param  string|null  $branch  Clinic branch to scope cases to; ignored if $attackRates is already provided.
     */
    public function getOutbreakSummary(?Collection $attackRates = null, ?string $branch = null): array
    {
        $attackRates ??= $this->calculateAttackRates($branch);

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
     * Get every affiliation (student college/department, or employee department)
     * with at least one real completed-visit case in the window. Unlike
     * calculateAttackRates(), this covers employees too and isn't capped to
     * top 5 — the "Cases by Affiliation" card scrolls through the full list.
     *
     * @param  string|null  $branch  Clinic branch to scope cases to. Null returns all branches.
     * @return Collection<int, array<string, mixed>>
     */
    public function getCasesByAffiliation(int $days = 7, ?string $branch = null): Collection
    {
        $since = now()->subDays($days)->startOfDay();
        $now = now();

        $studentCases = StudentAppointment::query()
            ->join('students', 'students.student_number', '=', 'student_appointments.student_number')
            ->where('student_appointments.status', 'completed')
            ->when($branch !== null, fn ($query) => $query->where('student_appointments.clinic_branch', $branch))
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->join('colleges', 'colleges.id', '=', 'students.college_id')
            ->select('colleges.name as college', 'students.department as department', DB::raw('COUNT(*) as case_count'))
            ->groupBy('colleges.name', 'students.department')
            ->get()
            ->map(fn ($row) => [
                'college' => $row->college,
                'department' => $row->department,
                'case_count' => (int) $row->case_count,
            ]);

        $employeeCases = StudentAppointment::query()
            ->join('employees', 'employees.employee_number', '=', 'student_appointments.employee_number')
            ->where('student_appointments.status', 'completed')
            ->when($branch !== null, fn ($query) => $query->where('student_appointments.clinic_branch', $branch))
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->join('departments', 'departments.id', '=', 'employees.department_id')
            ->select('departments.name as department', DB::raw('COUNT(*) as case_count'))
            ->groupBy('departments.name')
            ->get()
            ->map(fn ($row) => [
                'college' => null,
                'department' => $row->department,
                'case_count' => (int) $row->case_count,
            ]);

        return $studentCases->concat($employeeCases)->sortByDesc('case_count')->values();
    }

    /**
     * Build a daily, per-symptom case trend from completed appointments for the
     * epidemic curve. Symptoms come from the consultation_symptoms JSON the nurse
     * records during triage; only the most frequent ones in the window are broken
     * out individually, the rest are bucketed as "Other".
     *
     * Visits with no symptoms recorded contribute nothing — a symptom curve has
     * nothing to say about them.
     *
     * @param  string|null  $branch  Clinic branch to scope the curve to. Null (the default) keeps
     *                                the curve global — callers toggle branches via the $branch arg.
     * @return array{conditions: array<int, string>, series: array<int, array{date: string, counts: array<string, int>}>}
     */
    public function getConditionTrend(int $days = 90, int $topConditions = 5, ?string $branch = null): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $now = now();

        $cases = StudentAppointment::query()
            ->where('status', 'completed')
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
            ->whereRaw(
                'COALESCE(appointment_date, scheduled_at, created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->select(
                'consultation_symptoms',
                DB::raw('DATE(COALESCE(appointment_date, scheduled_at, created_at)) as day')
            )
            ->get()
            // One entry per visit: the day, plus the distinct symptoms logged on it.
            // A symptom recorded under two body regions is still a single case.
            ->map(fn ($appointment) => [
                'day' => $appointment->day,
                'symptoms' => $this->extractSymptomLabels($appointment->consultation_symptoms),
            ])
            ->filter(fn (array $case) => $case['symptoms'] !== [])
            ->values();

        $topLabels = $cases
            ->flatMap(fn (array $case) => $case['symptoms'])
            ->countBy()
            ->sortDesc()
            ->take($topConditions)
            ->keys()
            ->values();

        $distinctLabels = $cases->flatMap(fn (array $case) => $case['symptoms'])->unique();
        $hasOther = $distinctLabels->count() > $topLabels->count();
        $conditions = $hasOther ? $topLabels->collect()->push('Other')->values() : $topLabels;

        $casesByDay = $cases->groupBy('day');

        $series = collect(range($days - 1, 0))
            ->map(function (int $offset) use ($casesByDay, $topLabels): array {
                $dayKey = now()->subDays($offset)->startOfDay()->toDateString();
                $dayCases = $casesByDay->get($dayKey, collect());

                $counts = $topLabels->mapWithKeys(fn (string $label) => [
                    $label => $dayCases->filter(
                        fn (array $case) => in_array($label, $case['symptoms'], true)
                    )->count(),
                ])->all();

                // Each visit counts once per distinct off-top symptom it reported.
                $otherCount = $dayCases->sum(
                    fn (array $case) => count(array_diff($case['symptoms'], $topLabels->all()))
                );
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
     * Flatten a consultation_symptoms payload into distinct, display-ready symptom
     * labels. The column is nurse-typed free text, so entries are normalised
     * (whitespace collapsed, title-cased) to keep "fever" and "Fever" on one series,
     * and anything not shaped like a symptom string is skipped rather than thrown on.
     *
     * @return array<int, string>
     */
    public static function extractSymptomLabels(mixed $assessments): array
    {
        if (! is_array($assessments)) {
            return [];
        }

        return collect($assessments)
            ->flatMap(fn ($assessment) => is_array($assessment) ? ($assessment['symptoms'] ?? []) : [])
            ->filter(fn ($symptom) => is_string($symptom))
            ->map(fn (string $symptom) => Str::title(trim(preg_replace('/\s+/u', ' ', $symptom))))
            ->filter()
            ->unique()
            ->values()
            ->all();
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

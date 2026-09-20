<?php

namespace App\Services;

use App\Models\StudentAppointment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutbreakDetectionService
{
    /**
     * Trailing window (days, excluding today) used to compute the mean and
     * standard deviation each symptom/affiliation series is compared against.
     */
    public const BASELINE_DAYS = 7;

    /**
     * A day's case count must clear this floor before it can be flagged,
     * regardless of what the mean/stddev math says. Without it, a baseline
     * that has been flat at 0-1 cases/day (stddev ~0) would flag an
     * "Outbreak" the moment 2 people report the same symptom.
     */
    public const MIN_ABSOLUTE_CASES = 3;

    /**
     * Detect statistically anomalous symptom clusters across the entire
     * university (all clinic branches), broken out by affiliation
     * (student college/department, or employee department), using a
     * CDC EARS C1/C2-style trailing-mean + standard-deviation comparison.
     *
     * Deliberately does not accept a $branch parameter: outbreak detection
     * has to see every branch to catch a cluster that is only visible when
     * cases from different branches are combined.
     *
     * @return Collection<int, array{
     *     symptom_name: string,
     *     affiliation: string,
     *     current_cases: int,
     *     historical_mean: float,
     *     threshold: float,
     *     status: string,
     * }>
     */
    public function detectAnomalies(int $days = 14, bool $includeNormal = false): Collection
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $now = now();

        $rows = StudentAppointment::query()
            ->leftJoin('students', 'students.student_number', '=', 'student_appointments.student_number')
            ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
            ->leftJoin('employees', 'employees.employee_number', '=', 'student_appointments.employee_number')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->where('student_appointments.status', 'completed')
            ->whereRaw(
                'COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at) BETWEEN ? AND ?',
                [$since, $now]
            )
            ->select(
                'student_appointments.consultation_symptoms',
                DB::raw('DATE(COALESCE(student_appointments.appointment_date, student_appointments.scheduled_at, student_appointments.created_at)) as day'),
                'colleges.name as college',
                'students.department as student_department',
                'departments.name as employee_department'
            )
            ->get();

        // One entry per (day, affiliation, symptom); a visit contributes once
        // per distinct symptom it reported, same as extractSymptomLabels().
        $cases = $rows
            ->map(function ($row) {
                $affiliation = $row->college !== null
                    ? trim("{$row->college} - {$row->student_department}")
                    : ($row->employee_department ?? 'Unknown');

                return [
                    'day' => $row->day,
                    'affiliation' => $affiliation,
                    'symptoms' => OutbreakAnalyticsService::extractSymptomLabels($row->consultation_symptoms),
                ];
            })
            ->filter(fn (array $case) => $case['symptoms'] !== [])
            ->flatMap(fn (array $case) => collect($case['symptoms'])->map(fn (string $symptom) => [
                'day' => $case['day'],
                'affiliation' => $case['affiliation'],
                'symptom' => $symptom,
            ]));

        $today = $now->toDateString();

        $series = $cases->groupBy(fn (array $case) => "{$case['symptom']}|{$case['affiliation']}");

        return $series
            ->map(function (Collection $entries, string $key) use ($today) {
                [$symptom, $affiliation] = explode('|', $key, 2);

                $byDay = $entries->countBy('day');

                $currentCases = (int) ($byDay->get($today) ?? 0);

                $baselineDays = collect(range(1, self::BASELINE_DAYS))
                    ->map(fn (int $offset) => now()->subDays($offset)->toDateString());

                $baselineCounts = $baselineDays->map(fn (string $day) => (int) ($byDay->get($day) ?? 0));

                $mean = $baselineCounts->avg() ?? 0.0;
                $variance = $baselineCounts->isEmpty()
                    ? 0.0
                    : $baselineCounts->sum(fn (int $count) => ($count - $mean) ** 2) / $baselineCounts->count();
                $stddev = sqrt($variance);

                $outbreakThreshold = max($mean + 3 * $stddev, self::MIN_ABSOLUTE_CASES);
                $warningThreshold = max($mean + 2 * $stddev, self::MIN_ABSOLUTE_CASES);

                $status = match (true) {
                    $currentCases >= self::MIN_ABSOLUTE_CASES && $currentCases >= $outbreakThreshold => 'Outbreak',
                    $currentCases >= self::MIN_ABSOLUTE_CASES && $currentCases >= $warningThreshold => 'Warning',
                    default => 'Normal',
                };

                return [
                    'symptom_name' => $symptom,
                    'affiliation' => $affiliation,
                    'current_cases' => $currentCases,
                    'historical_mean' => round($mean, 2),
                    'threshold' => round($outbreakThreshold, 2),
                    'status' => $status,
                ];
            })
            ->values()
            ->when(! $includeNormal, fn (Collection $rows) => $rows->reject(fn (array $row) => $row['status'] === 'Normal'))
            ->sortBy([
                [fn (array $row) => match ($row['status']) {
                    'Outbreak' => 0,
                    'Warning' => 1,
                    default => 2,
                }, 'asc'],
                ['current_cases', 'desc'],
            ])
            ->values();
    }
}

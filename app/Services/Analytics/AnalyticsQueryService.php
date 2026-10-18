<?php

namespace App\Services\Analytics;

use App\Models\StudentAppointment;
use App\Services\OutbreakAnalyticsService;
use App\Services\OutbreakDetectionService;
use App\Support\Analytics\AnalyticsTables as T;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The single query layer behind the Outbreak Analytics dashboard and its
 * drill-through lists. Every number is computed here from the analytics tables,
 * so a tile, a chart point and the list behind it cannot disagree.
 *
 * Options accepted by the builders:
 *  - between: [from, to] replaces the window with an explicit span
 *  - day: 'Y-m-d' restricts to one day instead of the window
 *  - today: true restricts to today and ignores the window
 *  - cases: false lists every completed consultation instead of cases only
 */
class AnalyticsQueryService
{
    public const DRILL_SORTS = [
        'consulted_at' => 'f.consulted_at',
        'consultation_id' => 'f.consultation_id',
        'patient_type' => 'a.patient_type',
        'unit' => 'a.unit_name',
        'branch' => 'b.name',
        'source' => 'f.source',
        'staff' => 'st.name',
    ];

    public function __construct(private OutbreakAnalyticsService $legacy) {}

    // ─── Shared building blocks ────────────────────────────────────────────

    public static function dateKey(CarbonImmutable|\Carbon\CarbonInterface|string $date): int
    {
        return (int) CarbonImmutable::parse($date)->format('Ymd');
    }

    /** Consultation-level query (one row per consultation) with the shared filters applied. */
    public function consultations(AnalyticsFilters $f, array $options = []): Builder
    {
        $cases = $options['cases'] ?? true;

        $query = DB::table(T::table(T::FACT_CONSULTATION).' as f')
            ->join(T::table(T::DIM_AFFILIATION).' as a', 'a.affiliation_key', '=', 'f.affiliation_key');

        $this->applyDate($query, 'f.date_key', $f, $options);
        $this->applyCommon($query, $f);

        if ($f->symptoms !== []) {
            $query->whereExists(function ($sub) use ($f, $cases) {
                $sub->select(DB::raw(1))
                    ->from(T::table(T::FACT_SYMPTOM).' as fs')
                    ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
                    ->whereColumn('fs.consultation_id', 'f.consultation_id')
                    ->whereIn('s.name', $f->symptoms);
                if ($cases) {
                    $sub->where('fs.is_case', true);
                }
            });
        } elseif ($cases) {
            $query->where('f.is_case', true);
        }

        return $query;
    }

    /** Symptom-level query (one row per case symptom) with the same filters. */
    private function symptomCases(AnalyticsFilters $f, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $query = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
            ->join(T::table(T::FACT_CONSULTATION).' as f', 'f.consultation_id', '=', 'fs.consultation_id')
            ->join(T::table(T::DIM_AFFILIATION).' as a', 'a.affiliation_key', '=', 'f.affiliation_key')
            ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
            ->where('fs.is_case', true)
            ->whereBetween('fs.date_key', [self::dateKey($from), self::dateKey($to)]);

        $this->applyCommon($query, $f);

        if ($f->symptoms !== []) {
            $query->whereIn('s.name', $f->symptoms);
        }

        return $query;
    }

    private function applyDate(Builder $query, string $column, AnalyticsFilters $f, array $options): void
    {
        if (isset($options['between'])) {
            $query->whereBetween($column, [self::dateKey($options['between'][0]), self::dateKey($options['between'][1])]);
        } elseif (isset($options['day'])) {
            $query->where($column, self::dateKey($options['day']));
        } elseif ($options['today'] ?? false) {
            $query->where($column, self::dateKey(CarbonImmutable::today()));
        } else {
            [$start, $end] = $f->window();
            $query->whereBetween($column, [self::dateKey($start), self::dateKey($end)]);
        }
    }

    private function applyCommon(Builder $query, AnalyticsFilters $f): void
    {
        $query
            ->when($f->patientType !== null, fn ($q) => $q->where('a.patient_type', $f->patientType))
            ->when($f->units !== [], fn ($q) => $q->whereIn('f.affiliation_key', $f->units))
            ->when($f->branches !== [], fn ($q) => $q->whereIn('f.branch_key', $f->branches))
            ->when($f->sources !== [], fn ($q) => $q->whereIn('f.source', $f->sources));
    }

    // ─── Tiles ─────────────────────────────────────────────────────────────

    /** Today's completed consultations. Follows branch, type, unit and source, never the date range or symptoms. */
    public function consultationsToday(AnalyticsFilters $f): int
    {
        return $this->consultations($f->with(['symptoms' => []]), ['today' => true, 'cases' => false])->count();
    }

    public function casesInWindow(AnalyticsFilters $f): int
    {
        return $this->consultations($f)->count();
    }

    // ─── Cases by affiliation ──────────────────────────────────────────────

    /** @return Collection<int, array<string, mixed>> */
    public function casesByAffiliation(AnalyticsFilters $f): Collection
    {
        return $this->consultations($f)
            ->select('f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.unit_type', 'a.population', 'a.population_source')
            ->selectRaw('COUNT(*) as cases')
            ->groupBy('f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.unit_type', 'a.population', 'a.population_source')
            ->orderByDesc('cases')
            ->orderBy('a.unit_name')
            ->get()
            ->map(fn ($row) => [
                'unit_key' => (int) $row->affiliation_key,
                'unit_name' => $row->unit_name,
                'patient_type' => $row->patient_type,
                'unit_type' => $row->unit_type,
                'cases' => (int) $row->cases,
                'population' => (int) $row->population,
                'attack_rate' => $this->attackRate((int) $row->cases, (int) $row->population),
            ]);
    }

    /** The unit with the highest attack rate, plus the alert threshold it is judged against. */
    public function attackRateAlert(AnalyticsFilters $f, ?Collection $units = null): array
    {
        $top = ($units ?? $this->casesByAffiliation($f))
            ->reject(fn (array $u) => $u['attack_rate'] === null || $u['unit_name'] === AnalyticsRefreshService::UNASSIGNED)
            ->sortByDesc('attack_rate')
            ->first();

        return [
            'rate' => $top['attack_rate'] ?? 0.0,
            'unit_name' => $top['unit_name'] ?? null,
            'patient_type' => $top['patient_type'] ?? null,
            'threshold' => $this->legacy->attackRateThreshold(),
        ];
    }

    private function attackRate(int $cases, int $population): ?float
    {
        return $population > 0 ? round($cases / $population * 100, 1) : null;
    }

    // ─── Clusters (symptom x college or office) ────────────────────────────

    /**
     * One row per symptom and unit with cases in the window. Status applies the
     * outbreak rule to every day of the window: at least MIN_ABSOLUTE_CASES
     * cases on the day and at least mean + 3 SD of the previous seven days.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function clusters(AnalyticsFilters $f): Collection
    {
        [$start, $end] = $f->window();
        $baselineDays = OutbreakDetectionService::BASELINE_DAYS;

        $rows = $this->symptomCases($f, $start->subDays($baselineDays), $end)
            ->select('fs.symptom_key', 's.name as symptom', 'f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.population', 'fs.date_key')
            ->selectRaw('COUNT(*) as n')
            ->groupBy('fs.symptom_key', 's.name', 'f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.population', 'fs.date_key')
            ->get();

        $dayOffset = fn (int $i) => self::dateKey($start->addDays($i));

        return $rows
            ->groupBy(fn ($row) => $row->symptom_key.'|'.$row->affiliation_key)
            ->map(function (Collection $group) use ($f, $start, $baselineDays, $dayOffset) {
                $counts = $group->pluck('n', 'date_key')->map(fn ($n) => (int) $n);
                $first = $group->first();

                $cases = 0;
                $firstOutbreakDay = null;
                $firstOutbreakThreshold = null;
                $peakDay = null;
                $peakCount = 0;
                $peakThreshold = null;
                $firstCaseDay = null;

                for ($i = 0; $i < $f->days; $i++) {
                    $key = $dayOffset($i);
                    $count = (int) ($counts[$key] ?? 0);
                    $cases += $count;

                    if ($count === 0) {
                        continue;
                    }

                    $baseline = [];
                    for ($b = 1; $b <= $baselineDays; $b++) {
                        $baseline[] = (int) ($counts[$dayOffset($i - $b)] ?? 0);
                    }
                    $threshold = OutbreakThreshold::forBaseline($baseline);
                    $day = $start->addDays($i);

                    $firstCaseDay ??= $day;
                    if ($count > $peakCount) {
                        [$peakCount, $peakDay, $peakThreshold] = [$count, $day, $threshold];
                    }
                    if ($firstOutbreakDay === null && OutbreakThreshold::isOutbreak($count, $threshold)) {
                        [$firstOutbreakDay, $firstOutbreakThreshold] = [$day, $threshold];
                    }
                }

                if ($cases === 0) {
                    return null;
                }

                $isOutbreak = $firstOutbreakDay !== null;

                return [
                    'status' => $isOutbreak ? 'Outbreak' : 'Below threshold',
                    'symptom' => $first->symptom,
                    'unit_key' => (int) $first->affiliation_key,
                    'unit_name' => $first->unit_name,
                    'patient_type' => $first->patient_type,
                    'cases' => $cases,
                    'threshold' => round($isOutbreak ? $firstOutbreakThreshold : $peakThreshold, 1),
                    'attack_rate' => $this->attackRate($cases, (int) $first->population),
                    'first_detected' => ($isOutbreak ? $firstOutbreakDay : $firstCaseDay)->toDateString(),
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                return [$a['status'] === 'Outbreak' ? 0 : 1, -($a['attack_rate'] ?? -1), -$a['cases']]
                    <=> [$b['status'] === 'Outbreak' ? 0 : 1, -($b['attack_rate'] ?? -1), -$b['cases']];
            })
            ->values();
    }

    // ─── Epidemic curve ────────────────────────────────────────────────────

    /**
     * Daily cases for exactly the selected window. total counts distinct
     * consultations (it adds up to the Cases tile); symptoms break the same
     * days down per case symptom. mean and threshold apply the outbreak rule
     * to the daily total, using the seven days before each day.
     *
     * @return array{days: array<int, array<string, mixed>>, symptoms: array<int, string>, total: int}
     */
    public function epidemicCurve(AnalyticsFilters $f): array
    {
        [$start, $end] = $f->window();
        $baselineDays = OutbreakDetectionService::BASELINE_DAYS;

        $totals = $this->consultations($f, ['between' => [$start->subDays($baselineDays), $end]])
            ->select('f.date_key')->selectRaw('COUNT(*) as n')->groupBy('f.date_key')
            ->pluck('n', 'date_key')->map(fn ($n) => (int) $n);

        $bySymptom = $this->symptomCases($f, $start, $end)
            ->select('fs.date_key', 's.name')->selectRaw('COUNT(*) as n')->groupBy('fs.date_key', 's.name')
            ->get()->groupBy('date_key');

        $days = [];
        $present = [];
        for ($i = 0; $i < $f->days; $i++) {
            $date = $start->addDays($i);
            $key = self::dateKey($date);

            $baseline = [];
            for ($b = 1; $b <= $baselineDays; $b++) {
                $baseline[] = (int) ($totals[self::dateKey($date->subDays($b))] ?? 0);
            }

            $counts = [];
            foreach ($bySymptom->get($key, collect()) as $row) {
                $counts[$row->name] = (int) $row->n;
                $present[$row->name] = true;
            }

            $days[] = [
                'date' => $date->toDateString(),
                'total' => (int) ($totals[$key] ?? 0),
                'mean' => round(OutbreakThreshold::mean($baseline), 2),
                'threshold' => round(OutbreakThreshold::forBaseline($baseline), 2),
                'counts' => $counts,
            ];
        }

        return [
            'days' => $days,
            'symptoms' => array_values(array_filter(SymptomNormalizer::TRACKED, fn ($s) => isset($present[$s]))),
            'total' => array_sum(array_column($days, 'total')),
        ];
    }

    // ─── Drill-through ─────────────────────────────────────────────────────

    public function drillThrough(AnalyticsFilters $f, array $options, string $sort, string $dir, int $perPage = 25): LengthAwarePaginator
    {
        $sortColumn = self::DRILL_SORTS[$sort] ?? self::DRILL_SORTS['consulted_at'];

        $page = $this->consultations($f, $options)
            ->join(T::table(T::DIM_PATIENT).' as p', 'p.patient_key', '=', 'f.patient_key')
            ->leftJoin(T::table(T::DIM_BRANCH).' as b', 'b.branch_key', '=', 'f.branch_key')
            ->leftJoin(T::table(T::DIM_STAFF).' as st', 'st.staff_key', '=', 'f.staff_key')
            ->select(
                'f.consultation_id', 'f.consulted_at', 'f.source', 'f.is_case', 'f.is_follow_up',
                'p.masked_id', 'a.patient_type', 'a.unit_name', 'b.name as branch', 'st.name as staff',
            )
            ->orderBy($sortColumn, strtolower($dir) === 'asc' ? 'asc' : 'desc')
            ->orderBy('f.consultation_id', 'desc')
            ->paginate($perPage);

        $symptoms = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
            ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
            ->whereIn('fs.consultation_id', $page->pluck('consultation_id'))
            ->orderBy('s.symptom_key')
            ->get(['fs.consultation_id', 's.name'])
            ->groupBy('consultation_id');

        $page->getCollection()->transform(fn ($row) => [
            'consultation_id' => (int) $row->consultation_id,
            'consulted_at' => $row->consulted_at,
            'patient_id' => $row->masked_id,
            'patient_type' => $row->patient_type,
            'unit' => $row->unit_name,
            'symptoms' => ($symptoms[$row->consultation_id] ?? collect())->pluck('name')->all(),
            'branch' => $row->branch,
            'source' => $row->source,
            'staff' => $row->staff,
            'is_follow_up' => (bool) $row->is_follow_up,
        ]);

        return $page;
    }

    /**
     * Full patient IDs for the given consultations. Only call this after the
     * caller has verified the viewer may reveal IDs; the analytics tables never
     * hold them, so they come straight from the clinical record.
     *
     * @param  array<int, int>  $consultationIds
     * @return array<int, string>
     */
    public function fullPatientIds(array $consultationIds): array
    {
        return StudentAppointment::query()
            ->whereIn('id', $consultationIds)
            ->get(['id', 'student_number', 'employee_number'])
            ->mapWithKeys(fn (StudentAppointment $a) => [$a->id => (string) ($a->student_number ?? $a->employee_number)])
            ->all();
    }

    // ─── Filter options and provenance ─────────────────────────────────────

    /** @return array<string, mixed> */
    public function filterOptions(): array
    {
        return [
            'units' => DB::table(T::table(T::DIM_AFFILIATION))
                ->orderBy('patient_type')->orderBy('unit_name')
                ->get(['affiliation_key', 'unit_name', 'patient_type'])
                ->map(fn ($u) => ['key' => (int) $u->affiliation_key, 'name' => $u->unit_name, 'type' => $u->patient_type])->all(),
            'symptoms' => SymptomNormalizer::TRACKED,
            'branches' => DB::table(T::table(T::DIM_BRANCH))->orderBy('name')
                ->get(['branch_key', 'name'])->map(fn ($b) => ['key' => (int) $b->branch_key, 'name' => $b->name])->all(),
        ];
    }

    /** @return array{updated_at: ?string, last_consultation_at: ?string} */
    public function provenance(): array
    {
        $table = DB::table(T::table(T::FACT_CONSULTATION));

        return [
            'updated_at' => $table->max('refreshed_at'),
            'last_consultation_at' => $table->max('consulted_at'),
        ];
    }
}

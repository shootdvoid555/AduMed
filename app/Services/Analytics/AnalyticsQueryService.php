<?php

namespace App\Services\Analytics;

use App\Models\OutbreakReview;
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
                    ->whereIn('s.normalized_name', $this->normalizedSymptoms($f));
                if ($cases) {
                    $sub->where('fs.is_case', true);
                }
            });
        } elseif ($cases) {
            $query->where('f.is_case', true);
        }

        return $query;
    }

    /**
     * Symptom-level query (one row per case symptom) with the same filters.
     *
     * casesOnly: false drops the fs.is_case restriction, counting every
     * recorded symptom rather than outbreak-tracked cases only. Used by
     * symptomTotals() for reports; dashboard callers keep the default.
     */
    private function symptomCases(AnalyticsFilters $f, CarbonImmutable $from, CarbonImmutable $to, bool $casesOnly = true): Builder
    {
        $query = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
            ->join(T::table(T::FACT_CONSULTATION).' as f', 'f.consultation_id', '=', 'fs.consultation_id')
            ->join(T::table(T::DIM_AFFILIATION).' as a', 'a.affiliation_key', '=', 'f.affiliation_key')
            ->join(T::table(T::DIM_SYMPTOM).' as s', 's.symptom_key', '=', 'fs.symptom_key')
            ->when($casesOnly, fn ($q) => $q->where('fs.is_case', true))
            ->whereBetween('fs.date_key', [self::dateKey($from), self::dateKey($to)]);

        $this->applyCommon($query, $f);

        if ($f->symptoms !== []) {
            $query->whereIn('s.normalized_name', $this->normalizedSymptoms($f));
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

    /** @return array<int, string> */
    private function normalizedSymptoms(AnalyticsFilters $f): array
    {
        return array_map([SymptomNormalizer::class, 'normalize'], $f->symptoms);
    }

    private function applyCommon(Builder $query, AnalyticsFilters $f): void
    {
        $query
            ->when($f->patientType !== null, fn ($q) => $q->where('a.patient_type', $f->patientType))
            ->when($f->units !== [] || $f->colleges !== [] || $f->departments !== [], function ($q) use ($f) {
                // College or office is one filter: ids of colleges and departments (and any
                // explicit affiliation keys) combine with OR, then AND with the other filters.
                $q->whereIn('f.affiliation_key', function ($sub) use ($f) {
                    $sub->select('u.affiliation_key')->from(T::table(T::DIM_AFFILIATION).' as u')
                        ->where(function ($or) use ($f) {
                            if ($f->colleges !== []) {
                                $or->orWhereIn('u.college_id', $f->colleges);
                            }
                            if ($f->departments !== []) {
                                $or->orWhereIn('u.department_id', $f->departments);
                            }
                            if ($f->units !== []) {
                                $or->orWhereIn('u.affiliation_key', $f->units);
                            }
                        });
                });
            })
            ->when($f->branches !== [], fn ($q) => $q->whereIn('f.branch_key', $f->branches))
            ->when($f->sources !== [], fn ($q) => $q->whereIn('f.source', $f->sources));
    }

    // ─── Tiles ─────────────────────────────────────────────────────────────

    /** Today's completed consultations. Follows branch, type, unit and source, never the date range or symptoms. */
    public function consultationsToday(AnalyticsFilters $f): int
    {
        return $this->consultations($f->with(['symptoms' => []]), ['today' => true, 'cases' => false])->count();
    }

    /**
     * Today's completed consultations, grouped by source and by unit. Same
     * scope as consultationsToday() (ignores the date range and symptoms),
     * used by the Consultations Today detail modal.
     *
     * @return array{bySource: Collection<int, array{source: string, count: int}>, byUnit: Collection<int, array{unit_name: string, count: int}>}
     */
    public function consultationsTodayBreakdown(AnalyticsFilters $f): array
    {
        $base = fn () => $this->consultations($f->with(['symptoms' => []]), ['today' => true, 'cases' => false]);

        $bySource = $base()
            ->select('f.source')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('f.source')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['source' => $row->source, 'count' => (int) $row->count]);

        $byUnit = $base()
            ->select('a.unit_name')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('a.unit_name')
            ->orderByDesc('count')
            ->orderBy('a.unit_name')
            ->get()
            ->map(fn ($row) => ['unit_name' => $row->unit_name, 'count' => (int) $row->count]);

        return ['bySource' => $bySource, 'byUnit' => $byUnit];
    }

    public function casesInWindow(AnalyticsFilters $f): int
    {
        return $this->consultations($f)->count();
    }

    /**
     * Case counts per symptom for any date range. Same rules as the dashboard
     * (analytics tables, outbreak-tracked symptoms by default), so a report
     * matches a widget. Pass casesOnly: false to count every recorded
     * symptom instead, for reports that intentionally cover more than
     * outbreak-tracked cases.
     *
     * @return Collection<int, array{disease: string, total: int}>
     */
    public function symptomTotals(AnalyticsFilters $f, CarbonImmutable $from, CarbonImmutable $to, bool $casesOnly = true): Collection
    {
        return $this->symptomCases($f, $from, $to, $casesOnly)
            ->select('s.name')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('s.name')
            ->orderByDesc('total')
            ->orderBy('s.name')
            ->get()
            ->map(fn ($r) => ['disease' => $r->name, 'total' => (int) $r->total]);
    }

    // ─── Cases by affiliation ──────────────────────────────────────────────

    /** @return Collection<int, array<string, mixed>> */
    public function casesByAffiliation(AnalyticsFilters $f): Collection
    {
        return $this->consultations($f)
            ->select('f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.unit_type', 'a.population', 'a.population_source', 'a.college_id', 'a.department_id')
            ->selectRaw('COUNT(*) as cases')
            ->groupBy('f.affiliation_key', 'a.unit_name', 'a.patient_type', 'a.unit_type', 'a.population', 'a.population_source', 'a.college_id', 'a.department_id')
            ->orderByDesc('cases')
            ->orderBy('a.unit_name')
            ->get()
            ->map(fn ($row) => [
                'unit_key' => (int) $row->affiliation_key,
                'college_id' => $row->college_id !== null ? (int) $row->college_id : null,
                'department_id' => $row->department_id !== null ? (int) $row->department_id : null,
                'unit_name' => $row->unit_name,
                'patient_type' => $row->patient_type,
                'unit_type' => $row->unit_type,
                'cases' => (int) $row->cases,
                'population' => (int) $row->population,
                'attack_rate' => $this->attackRate((int) $row->cases, (int) $row->population),
                // false while this unit is still on the live registered-accounts
                // count rather than an imported masterlist value. An understated
                // denominator (e.g. a tiny live count for a unit HR's real
                // headcount is much larger) would otherwise look like a real
                // spike, so these are excluded from the Attack Rate Alert
                // ranking entirely rather than risk an inflated rate.
                'has_masterlist_population' => $row->population_source !== AnalyticsRefreshService::POPULATION_SOURCE,
            ]);
    }

    /** The unit with the highest attack rate, plus the alert threshold it is judged against. */
    public function attackRateAlert(AnalyticsFilters $f, ?Collection $units = null): array
    {
        $top = ($units ?? $this->casesByAffiliation($f))
            ->reject(fn (array $u) => $u['attack_rate'] === null
                || $u['unit_name'] === AnalyticsRefreshService::UNASSIGNED
                || $u['cases'] < OutbreakDetectionService::MIN_ABSOLUTE_CASES
                || ! $u['has_masterlist_population'])
            ->sortByDesc('attack_rate')
            ->first();

        $threshold = $this->legacy->attackRateThreshold();

        return [
            'rate' => $top['attack_rate'] ?? 0.0,
            'unit_name' => $top['unit_name'] ?? null,
            'patient_type' => $top['patient_type'] ?? null,
            'threshold' => $threshold,
            // Judged on the unrounded rate so a displayed 0.3% that is really
            // 0.2877% does not count as reaching a 0.3% threshold. A threshold
            // of 0 means "off", not "everything exceeds it".
            'exceeds' => $top !== null
                && $threshold > 0
                && $top['population'] > 0
                && ($top['cases'] / $top['population'] * 100) >= $threshold,
        ];
    }

    /** Capped at 100: cases can exceed population when a masterlist headcount is outdated, but the displayed rate never implies more than everyone there is sick. */
    private function attackRate(int $cases, int $population): ?float
    {
        return $population > 0 ? min(100.0, round($cases / $population * 100, 1)) : null;
    }

    // ─── Clusters (symptom x college or office) ────────────────────────────

    /**
     * One row per symptom and unit with cases in the window. A day trips when
     * the symptom's cases over that day and the six before it (a rolling
     * seven-day total) reach OutbreakThreshold::requiredCases(): the hard-coded
     * minimum, or the configured attack-rate percentage of the unit's
     * population, whichever is higher. A tripped rule is a Warning, not an
     * Outbreak: it only becomes Outbreak once staff
     * confirm it (and Dismissed if staff dismiss it) via outbreak_reviews,
     * keyed to the cluster's current episode (the contiguous run of tripped
     * days ending at or before the window's last day). A cluster that goes
     * quiet and trips again later starts a new episode and is a fresh
     * Warning, even if an earlier episode was confirmed or dismissed.
     *
     * @param  ?array{0: CarbonImmutable, 1: CarbonImmutable}  $between  explicit window, replacing $f->window() and its fixed day counts (3, 7, 14, 30). Used by reports with an arbitrary date range.
     * @return Collection<int, array<string, mixed>>
     */
    public function clusters(AnalyticsFilters $f, ?array $between = null): Collection
    {
        [$start, $end] = $between ?? $f->window();
        $days = $between !== null ? $start->diffInDays($end) + 1 : $f->days;
        $windowDays = OutbreakThreshold::WINDOW_DAYS;
        $thresholdPercent = $this->legacy->attackRateThreshold();

        $rows = $this->symptomCases($f, $start->subDays($windowDays - 1), $end)
            ->select('fs.symptom_key', 's.name as symptom', 'f.affiliation_key', 'a.unit_name', 'a.unit_type', 'a.patient_type', 'a.population', 'a.college_id', 'a.department_id', 'fs.date_key')
            ->selectRaw('COUNT(*) as n')
            ->groupBy('fs.symptom_key', 's.name', 'f.affiliation_key', 'a.unit_name', 'a.unit_type', 'a.patient_type', 'a.population', 'a.college_id', 'a.department_id', 'fs.date_key')
            ->get();

        $dayOffset = fn (int $i) => self::dateKey($start->addDays($i));
        $reviews = $this->currentReviews();

        return $rows
            ->groupBy(fn ($row) => $row->symptom_key.'|'.$row->affiliation_key)
            ->map(function (Collection $group) use ($start, $windowDays, $thresholdPercent, $dayOffset, $reviews, $days) {
                $counts = $group->pluck('n', 'date_key')->map(fn ($n) => (int) $n);
                $first = $group->first();

                // Cases the unit needs: the hard-coded floor, or the configured
                // percentage of its population, whichever is higher.
                $required = OutbreakThreshold::requiredCases((int) $first->population, $thresholdPercent);

                $cases = 0;
                $firstCaseDay = null;
                /** @var array<int, array{day: \Carbon\CarbonImmutable, threshold: int}> */
                $trippedDays = [];

                for ($i = 0; $i < $days; $i++) {
                    $count = (int) ($counts[$dayOffset($i)] ?? 0);
                    $cases += $count;

                    $day = $start->addDays($i);
                    if ($count > 0) {
                        $firstCaseDay ??= $day;
                    }

                    // Rolling total: this day and the days before it. Evaluated
                    // on quiet days too, so a cluster that is still inside its
                    // window stays one episode instead of splitting.
                    $windowTotal = 0;
                    for ($b = 0; $b < $windowDays; $b++) {
                        $windowTotal += (int) ($counts[$dayOffset($i - $b)] ?? 0);
                    }

                    if (OutbreakThreshold::isOutbreak($windowTotal, $required)) {
                        $trippedDays[$i] = ['day' => $day, 'threshold' => $required];
                    }
                }

                if ($cases === 0) {
                    return null;
                }

                // The current episode is the most recent contiguous run of
                // tripped days: walk backward from the last tripped day
                // while the day indexes stay consecutive.
                $episodeStart = null;
                $episodeEnd = null;
                if ($trippedDays !== []) {
                    $indexes = array_keys($trippedDays);
                    $lastIndex = end($indexes);
                    $runStart = $lastIndex;
                    while (isset($trippedDays[$runStart - 1])) {
                        $runStart--;
                    }
                    $episodeStart = $trippedDays[$runStart]['day'];
                    $episodeEnd = $trippedDays[$lastIndex]['day'];
                }

                $tripped = $episodeStart !== null;
                $status = 'Below threshold';
                $review = null;

                if ($tripped) {
                    $reviewKey = OutbreakReview::keyFor($first->symptom, $first->unit_type, $first->unit_name, $first->patient_type, $episodeStart->toDateString());
                    $decision = $reviews->get($reviewKey);
                    $status = match ($decision?->status) {
                        OutbreakReview::STATUS_CONFIRMED => 'Outbreak',
                        OutbreakReview::STATUS_DISMISSED => 'Dismissed',
                        default => 'Warning',
                    };
                    if ($decision !== null) {
                        $review = [
                            'id' => $decision->id,
                            'status' => $decision->status,
                            'by' => $decision->decidedBy?->user?->name ?? 'Unknown',
                            'at' => $decision->decided_at->toIso8601String(),
                            'note' => $decision->note,
                        ];
                    }
                }

                return [
                    'status' => $status,
                    'symptom' => $first->symptom,
                    'symptom_key' => (int) $first->symptom_key,
                    'unit_key' => (int) $first->affiliation_key,
                    'unit_type' => $first->unit_type,
                    'college_id' => $first->college_id !== null ? (int) $first->college_id : null,
                    'department_id' => $first->department_id !== null ? (int) $first->department_id : null,
                    'unit_name' => $first->unit_name,
                    'patient_type' => $first->patient_type,
                    'cases' => $cases,
                    'threshold' => $required,
                    'attack_rate' => $this->attackRate($cases, (int) $first->population),
                    'first_detected' => ($tripped ? $episodeStart : $firstCaseDay)->toDateString(),
                    'episode_start' => $episodeStart?->toDateString(),
                    'episode_end' => $episodeEnd?->toDateString(),
                    'review' => $review,
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                $rank = fn (array $c) => match ($c['status']) {
                    'Warning' => 0,
                    'Outbreak' => 1,
                    'Dismissed' => 2,
                    default => 3,
                };

                return [$rank($a), -($a['attack_rate'] ?? -1), -$a['cases']]
                    <=> [$rank($b), -($b['attack_rate'] ?? -1), -$b['cases']];
            })
            ->values();
    }

    /** Every review keyed for O(1) lookup while building cluster rows; the table is small, never paginated. */
    private function currentReviews(): Collection
    {
        return OutbreakReview::query()->with('decidedBy.user')->get()
            ->keyBy(fn (OutbreakReview $r) => OutbreakReview::keyFor($r->symptom_name, $r->unit_type, $r->unit_name, $r->patient_type, $r->episode_start->toDateString()));
    }

    // ─── Epidemic curve ────────────────────────────────────────────────────

    /** Symptoms drawn as their own line; any further ones are grouped as "Other". */
    public const CURVE_SYMPTOM_LIMIT = 8;

    /**
     * Daily cases for exactly the selected window. total counts distinct
     * consultations (it adds up to the Cases tile); counts break the same days
     * down per case symptom, keyed by symptom_key. The most frequent symptoms
     * (CURVE_SYMPTOM_LIMIT) get their own series and the rest are grouped under
     * "other", with the full list returned in hidden.
     *
     * @return array{days: array<int, array<string, mixed>>, symptoms: array<int, array<string, mixed>>, hidden: array<int, array<string, mixed>>, total: int}
     */
    public function epidemicCurve(AnalyticsFilters $f): array
    {
        [$start, $end] = $f->window();

        $totals = $this->consultations($f, ['between' => [$start, $end]])
            ->select('f.date_key')->selectRaw('COUNT(*) as n')->groupBy('f.date_key')
            ->pluck('n', 'date_key')->map(fn ($n) => (int) $n);

        $rows = $this->symptomCases($f, $start, $end)
            ->select('fs.date_key', 'fs.symptom_key', 's.name')->selectRaw('COUNT(*) as n')
            ->groupBy('fs.date_key', 'fs.symptom_key', 's.name')
            ->get();

        $ranked = $rows->groupBy('symptom_key')
            ->map(fn (Collection $g) => ['key' => (int) $g->first()->symptom_key, 'name' => $g->first()->name, 'cases' => (int) $g->sum('n')])
            ->sortBy([['cases', 'desc'], ['name', 'asc']])
            ->values();
        $shown = $ranked->take(self::CURVE_SYMPTOM_LIMIT)->values();
        $hidden = $ranked->slice(self::CURVE_SYMPTOM_LIMIT)->values();
        $shownKeys = $shown->pluck('key')->flip();
        $byDay = $rows->groupBy('date_key');

        $days = [];
        for ($i = 0; $i < $f->days; $i++) {
            $date = $start->addDays($i);
            $key = self::dateKey($date);

            $counts = [];
            $other = 0;
            foreach ($byDay->get($key, collect()) as $row) {
                if ($shownKeys->has((int) $row->symptom_key)) {
                    $counts[(int) $row->symptom_key] = (int) $row->n;
                } else {
                    $other += (int) $row->n;
                }
            }

            $days[] = [
                'date' => $date->toDateString(),
                'total' => (int) ($totals[$key] ?? 0),
                'counts' => (object) $counts,
                'other' => $other,
            ];
        }

        return [
            'days' => $days,
            'symptoms' => $shown->all(),
            'hidden' => $hidden->all(),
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

    /**
     * Options for the filter bar. Colleges and departments come from the live
     * tables (active rows only) so a unit with no consultations yet is still
     * offered. Symptoms are whatever the refresh has discovered and that has
     * facts; there is no fixed list.
     *
     * @return array<string, mixed>
     */
    public function filterOptions(): array
    {
        return [
            'colleges' => \App\Models\College::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->all(),
            'departments' => \App\Models\Department::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($d) => ['id' => (int) $d->id, 'name' => $d->name])->all(),
            'symptoms' => DB::table(T::table(T::DIM_SYMPTOM).' as s')
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from(T::table(T::FACT_SYMPTOM).' as fs')->whereColumn('fs.symptom_key', 's.symptom_key'))
                ->orderBy('s.name')
                ->get(['s.symptom_key', 's.name', 's.is_tracked'])
                ->map(fn ($x) => ['key' => (int) $x->symptom_key, 'name' => $x->name, 'tracked' => (bool) $x->is_tracked])->all(),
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

<?php

namespace App\Services\Reports\Definitions;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Reports\ReportDefinition;
use App\Support\Analytics\AnalyticsTables;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OutbreakMonitoring implements ReportDefinition
{
    /** Most severe first, so a symptom tracked across several units gets its worst status. */
    private const STATUS_RANK = ['Outbreak' => 0, 'Warning' => 1, 'Dismissed' => 2, 'Below threshold' => 3];

    public function __construct(private AnalyticsQueryService $analytics) {}

    public function key(): string
    {
        return 'outbreak-monitoring';
    }

    public function title(): string
    {
        return 'Outbreak Monitoring & Threshold Alerts';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'disease', 'label' => 'Disease / Condition'],
            ['key' => 'total', 'label' => 'Cases in Date Range', 'align' => 'right'],
            ['key' => 'status', 'label' => 'Status', 'align' => 'center'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $f = new AnalyticsFilters(branches: $this->branchKeys($clinicId));

        $totals = $this->analytics->symptomTotals($f, $range->start, $range->end, casesOnly: false);

        $statusBySymptom = $this->analytics->clusters($f, [$range->start, $range->end])
            ->groupBy('symptom')
            ->map(fn (Collection $group) => $group->pluck('status')
                ->sort(fn ($a, $b) => (self::STATUS_RANK[$a] ?? 99) <=> (self::STATUS_RANK[$b] ?? 99))
                ->first());

        return $totals
            ->map(fn (array $row) => [
                'disease' => $row['disease'],
                'total' => $row['total'],
                'status' => $statusBySymptom->get($row['disease'], 'Not tracked'),
            ])
            ->sortByDesc('total')
            ->values();
    }

    public function supportsCompare(): bool
    {
        return true;
    }

    public function compareKey(): string
    {
        return 'disease';
    }

    public function compareValue(): string
    {
        return 'total';
    }

    public function comparesMainTable(): bool
    {
        return true;
    }

    /** Includes the current period's own status column, so DocumentBuilder can pass it through unmerged. */
    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        return $this->rows($filters, $range, $clinicId);
    }

    /** analytics_dim_branch.clinic_id is unique, so join on it, not on the name. */
    private function branchKeys(?int $clinicId): array
    {
        if (! $clinicId) {
            return [];
        }

        return DB::table(AnalyticsTables::table(AnalyticsTables::DIM_BRANCH))
            ->where('clinic_id', $clinicId)->pluck('branch_key')->map(fn ($k) => (int) $k)->all();
    }
}

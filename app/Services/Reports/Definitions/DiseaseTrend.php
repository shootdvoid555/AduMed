<?php

namespace App\Services\Reports\Definitions;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Reports\ReportDefinition;
use App\Support\Analytics\AnalyticsTables;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DiseaseTrend implements ReportDefinition
{
    public function __construct(private AnalyticsQueryService $analytics) {}

    public function key(): string
    {
        return 'disease-trend';
    }

    public function title(): string
    {
        return 'Disease and Symptom Case Count';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'disease', 'label' => 'Disease / Symptom'],
            ['key' => 'total', 'label' => 'Total Cases', 'align' => 'right', 'total' => true],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $f = new AnalyticsFilters(branches: $this->branchKeys($clinicId));

        return $this->analytics->symptomTotals($f, $range->start, $range->end, casesOnly: false);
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

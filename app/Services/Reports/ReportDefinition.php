<?php

namespace App\Services\Reports;

use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

interface ReportDefinition
{
    public function key(): string;

    public function title(): string;

    public function usesDateRange(): bool;

    /** @return list<array{key: string, label: string, align?: 'left'|'right'|'center', total?: bool}> total:true means sum this column */
    public function columns(): array;

    /** @param  array<string, mixed>  $filters  validated filters */
    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection;

    /** Whether this report offers a "Compare to" option at all. */
    public function supportsCompare(): bool;

    /** The field in compareRows() rows that identifies what is being compared (e.g. 'disease', 'item_name'). */
    public function compareKey(): string;

    /** The numeric field in compareRows() rows to compare. */
    public function compareValue(): string;

    /**
     * Whether the main table (columns()/rows()) itself switches to the
     * comparison shape. False for a report whose comparison lives in a
     * section instead (Provider Utilization compares its by-staff table,
     * never its main clinic/service table).
     */
    public function comparesMainTable(): bool;

    /**
     * Rows to compare, current or compared period. Usually rows() itself;
     * a report can return something else (e.g. aggregated totals) when a
     * plain row-by-row merge would not be meaningful.
     *
     * @param  array<string, mixed>  $filters  validated filters
     */
    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection;
}

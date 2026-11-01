<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

final class ReportDocument
{
    /**
     * @param  list<array{key: string, label: string, align?: string, total?: bool}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $filterLines  e.g. ["Category: Medicines"]
     * @param  array{name: string, role: string}|null  $approvedBy
     * @param  list<array{title: string, columns: array, rows: array, note?: string, position?: 'before'|'after', sheet?: bool}>  $sections
     *                                                                                                                                       Extra tables alongside the main one (e.g. the APE summary table, or Provider
     *                                                                                                                                       Utilization's by-staff table). 'position' places the table before or after the
     *                                                                                                                                       main table in the PDF (default 'after'); 'sheet' puts it on its own sheet in Excel.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $schoolYearLine,   // "S.Y. 2026-2027, 1st Semester" or ''
        public readonly string $rangeLine,        // "Sep 4, 2026 to Dec 12, 2026  |  All Branches"
        public readonly ?string $compareLine,     // "Compared with Sep 4, 2025 to Dec 12, 2025" or null
        public readonly array $filterLines,
        public readonly array $columns,
        public readonly array $rows,
        public readonly ?array $totals,
        public readonly CarbonImmutable $generatedAt,
        public readonly string $generatedBy,
        public readonly string $generatedByRole,
        public readonly ?array $approvedBy,
        public readonly ?string $dataAsOf = null,
        public readonly int $totalRows = 0,        // rows before any cap
        public readonly bool $truncated = false,
        public readonly array $sections = [],
    ) {}

    public function dateLabel(): string
    {
        return $this->generatedAt->format('F j, Y');
    }

    public function timeLabel(): string
    {
        return $this->generatedAt->format('g:i A');
    }
}

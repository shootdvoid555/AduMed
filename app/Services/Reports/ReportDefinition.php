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
}

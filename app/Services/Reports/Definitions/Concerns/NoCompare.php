<?php

namespace App\Services\Reports\Definitions\Concerns;

use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

/** For snapshot reports (usesDateRange() === false) that do not offer a "Compare to" option. */
trait NoCompare
{
    public function supportsCompare(): bool
    {
        return false;
    }

    public function compareKey(): string
    {
        return '';
    }

    public function compareValue(): string
    {
        return '';
    }

    public function comparesMainTable(): bool
    {
        return false;
    }

    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        return collect();
    }
}

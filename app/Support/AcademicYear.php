<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * No academic-year concept exists elsewhere in the app yet, so APE records
 * compute their own: school years run June through May, matching the local
 * academic calendar, formatted as "2026-2027".
 */
class AcademicYear
{
    public static function current(): string
    {
        return self::forDate(Date::now());
    }

    public static function forDate(CarbonInterface $date): string
    {
        $startYear = $date->month >= 6 ? $date->year : $date->year - 1;

        return "{$startYear}-".($startYear + 1);
    }
}

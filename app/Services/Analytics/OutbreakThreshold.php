<?php

namespace App\Services\Analytics;

use App\Services\OutbreakDetectionService;

/**
 * Outbreak rule for one symptom series: mean + 3 standard deviations of the
 * previous seven daily counts, with at least three cases on the day.
 *
 * This applies the same formula and constants as
 * OutbreakDetectionService::detectAnomalies() to any day, so the dashboard can
 * evaluate a past window. The detection service itself is untouched; a test
 * keeps the two in agreement.
 */
final class OutbreakThreshold
{
    /**
     * @param  array<int, int|float>  $baseline  the previous BASELINE_DAYS daily counts
     */
    public static function forBaseline(array $baseline): float
    {
        $count = count($baseline);
        $mean = $count === 0 ? 0.0 : array_sum($baseline) / $count;
        $variance = $count === 0
            ? 0.0
            : array_sum(array_map(fn ($c) => ($c - $mean) ** 2, $baseline)) / $count;

        return max($mean + 3 * sqrt($variance), OutbreakDetectionService::MIN_ABSOLUTE_CASES);
    }

    public static function mean(array $baseline): float
    {
        return count($baseline) === 0 ? 0.0 : array_sum($baseline) / count($baseline);
    }

    public static function isOutbreak(int $dayCount, float $threshold): bool
    {
        return $dayCount >= OutbreakDetectionService::MIN_ABSOLUTE_CASES && $dayCount >= $threshold;
    }
}

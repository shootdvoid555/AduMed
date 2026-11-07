<?php

namespace App\Services\Analytics;

use App\Services\OutbreakDetectionService;

/**
 * Outbreak rule for one symptom in one college or office.
 *
 * The number of cases needed scales with the unit's population:
 *
 *     required = max(MIN_ABSOLUTE_CASES, ceil(population * threshold% / 100))
 *
 * The hard-coded minimum is only a floor for tiny units; in a large college the
 * configured attack-rate percentage governs. A day trips when the symptom's
 * cases over that day and the six days before it (a rolling seven-day total)
 * reach the required count.
 */
final class OutbreakThreshold
{
    /** Days in the rolling window: the day itself plus the six before it. */
    public const WINDOW_DAYS = 7;

    /**
     * Cases a unit needs before a symptom cluster trips.
     *
     * The product is rounded to 6 decimals before the ceiling so floating-point
     * noise (e.g. 21.000000000000004) can never push an exact whole number of
     * cases up to the next one.
     */
    public static function requiredCases(int $population, float $thresholdPercent): int
    {
        $floor = OutbreakDetectionService::MIN_ABSOLUTE_CASES;

        if ($population <= 0 || $thresholdPercent <= 0) {
            return $floor;
        }

        $scaled = (int) ceil(round($population * $thresholdPercent / 100, 6));

        return max($floor, $scaled);
    }

    public static function isOutbreak(int $windowTotal, int $required): bool
    {
        return $windowTotal >= max($required, OutbreakDetectionService::MIN_ABSOLUTE_CASES);
    }
}

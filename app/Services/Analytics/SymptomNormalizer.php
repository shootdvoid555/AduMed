<?php

namespace App\Services\Analytics;

use App\Services\OutbreakAnalyticsService;

/**
 * Maps free-text symptoms from the consultation form onto the tracked list.
 * Anything that is not one of the named symptoms is grouped under "Other",
 * the same bucket the epidemic curve already uses.
 */
final class SymptomNormalizer
{
    public const OTHER = 'Other';

    /** Display names, in the order the filter lists them. */
    public const TRACKED = ['Fever', 'Muscle Aches', 'Cough', 'Colds', 'Headache', self::OTHER];

    private const ALIASES = [
        'fever' => 'Fever',
        'muscle aches' => 'Muscle Aches',
        'muscle ache' => 'Muscle Aches',
        'muscle pain' => 'Muscle Aches',
        'body aches' => 'Muscle Aches',
        'cough' => 'Cough',
        'colds' => 'Colds',
        'cold' => 'Colds',
        'headache' => 'Headache',
    ];

    /**
     * @return array<int, string> distinct tracked symptom names for one visit
     */
    public static function fromAssessments(mixed $assessments): array
    {
        $names = [];

        foreach (OutbreakAnalyticsService::extractSymptomLabels($assessments) as $label) {
            $names[] = self::ALIASES[mb_strtolower($label)] ?? self::OTHER;
        }

        return array_values(array_unique($names));
    }

    /** True for the five named symptoms, false for the "Other" bucket. */
    public static function isNamed(string $name): bool
    {
        return $name !== self::OTHER && in_array($name, self::TRACKED, true);
    }
}

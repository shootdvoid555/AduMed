<?php

namespace App\Services\Analytics;

use App\Services\OutbreakAnalyticsService;
use Illuminate\Support\Str;

/**
 * Cleans symptom names from the consultation form so small differences in
 * case or spacing do not create duplicates. It trims, ignores case and
 * collapses repeated spaces, and nothing more: spelling is never corrected and
 * different words are never merged.
 *
 * There is no fixed symptom list. Symptoms are discovered from consultations
 * and stored in the symptom dimension by the refresh.
 */
final class SymptomNormalizer
{
    /** Key used for matching: trimmed, lower case, single spaces. */
    public static function normalize(string $name): string
    {
        return mb_strtolower(Str::squish($name));
    }

    /**
     * Distinct display names for one visit. The display name is the cleaned,
     * title-cased label already used by the existing dashboard code.
     *
     * @return array<int, string>
     */
    public static function fromAssessments(mixed $assessments): array
    {
        $byKey = [];

        foreach (OutbreakAnalyticsService::extractSymptomLabels($assessments) as $label) {
            $byKey[self::normalize($label)] ??= $label;
        }

        return array_values($byKey);
    }
}

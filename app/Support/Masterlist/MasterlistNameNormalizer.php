<?php

namespace App\Support\Masterlist;

use Illuminate\Support\Str;

/**
 * Matches a name from an imported masterlist against a canonical department
 * or college name. Exact match only, after normalizing: case, surrounding
 * and repeated whitespace, curly vs straight apostrophes, "&" vs "and", and
 * any parenthetical abbreviation (e.g. "(HRMDO)"). Nothing here guesses a
 * close-but-different name as a match; that is what the alias table and the
 * unmatched-rows report are for.
 */
final class MasterlistNameNormalizer
{
    public static function normalize(string $name): string
    {
        $value = str_replace(['’', '‘'], "'", $name);
        $value = preg_replace('/\([^)]*\)/', '', $value) ?? $value;
        $value = str_replace('&', 'and', $value);

        return mb_strtolower(Str::squish($value));
    }
}

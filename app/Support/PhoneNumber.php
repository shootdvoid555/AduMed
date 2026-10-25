<?php

namespace App\Support;

/**
 * Philippine mobile number normalisation.
 *
 * Kept only for the already-applied migration
 * 2026_09_13_100000_normalize_existing_phone_numbers, which must still run on
 * a fresh database (including the test suite's). Phone numbers and SMS are
 * otherwise retired; nothing in the application calls this any more.
 */
final class PhoneNumber
{
    /**
     * Collapse any of the four formats Filipinos actually type
     * (+639XXXXXXXXX / 639XXXXXXXXX / 09XXXXXXXXX / 9XXXXXXXXX, with any
     * mix of spaces, dashes and parentheses) to 09XXXXXXXXX.
     *
     * Returns null for anything that is not a PH mobile number.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        // Strip formatting, keeping a leading + so we can tell +639… from 639….
        $digits = preg_replace('/[^0-9]/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        // PH mobile subscriber numbers are always 10 digits starting with 9.
        $subscriber = match (true) {
            // 9XXXXXXXXX
            strlen($digits) === 10 && str_starts_with($digits, '9') => $digits,
            // 09XXXXXXXXX
            strlen($digits) === 11 && str_starts_with($digits, '09') => substr($digits, 1),
            // 639XXXXXXXXX (covers +639…, which loses its + to the strip above)
            strlen($digits) === 12 && str_starts_with($digits, '639') => substr($digits, 2),
            default => null,
        };

        if ($subscriber === null) {
            return null;
        }

        return '0'.$subscriber;
    }
}

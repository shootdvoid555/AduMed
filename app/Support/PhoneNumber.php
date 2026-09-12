<?php

namespace App\Support;

/**
 * Philippine mobile number handling.
 *
 * Canonical storage form is the local one patients recognise: 09XXXXXXXXX
 * (11 digits). Everything that leaves the app converts on the way out —
 * E.164 for display/links, 639XXXXXXXXX for Semaphore.
 *
 * Landlines and ambiguous inputs are rejected rather than guessed at: the
 * clinic sends SMS, and a silently-mangled number is worse than a null one.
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

    /**
     * Whether the given value is a recognisable PH mobile number.
     */
    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /**
     * +639XXXXXXXXX, for tel: links and human-facing display.
     */
    public static function toE164(?string $value): ?string
    {
        $normalized = self::normalize($value);

        return $normalized === null ? null : '+63'.substr($normalized, 1);
    }

    /**
     * 639XXXXXXXXX — the form Semaphore's API documents for the `number` field.
     */
    public static function toSemaphore(?string $value): ?string
    {
        $normalized = self::normalize($value);

        return $normalized === null ? null : '63'.substr($normalized, 1);
    }

    /**
     * Mask for logs: 0917***4567. Reminder/alert log lines carry a patient's
     * name and appointment already; they must not also carry a full number.
     */
    public static function mask(?string $value): string
    {
        $normalized = self::normalize($value);

        if ($normalized === null) {
            return '***';
        }

        return substr($normalized, 0, 4).'***'.substr($normalized, -4);
    }
}

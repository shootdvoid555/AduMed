<?php

namespace App\Support;

/**
 * The SMS_ALLOWLIST staging safety net, in one place.
 *
 * With SMS_ALLOWLIST set, a deploy pointed at a copy of the production database
 * cannot text five hundred real students. Note that a suppressed message is
 * logged and returned from as a success, so anything reporting on delivery has
 * to consult this separately — the send itself will not look like a failure.
 */
final class SmsAllowlist
{
    /**
     * Normalized numbers, or [] when the allowlist is unset — which means
     * "no restriction", not "nobody".
     *
     * @return list<string>
     */
    public static function entries(): array
    {
        return collect(explode(',', (string) config('services.sms.allowlist', '')))
            ->map(fn (string $entry): ?string => PhoneNumber::normalize(trim($entry)))
            ->filter()
            ->values()
            ->all();
    }

    public static function isEnforced(): bool
    {
        return self::entries() !== [];
    }

    public static function permits(?string $to): bool
    {
        $entries = self::entries();

        if ($entries === []) {
            return true;
        }

        return in_array(PhoneNumber::normalize($to), $entries, true);
    }
}

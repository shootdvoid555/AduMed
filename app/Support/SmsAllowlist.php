<?php

namespace App\Support;

/**
 * The SMS_ALLOWLIST staging safety net, in one place.
 *
 * Shared by SemaphoreSmsProvider, which enforces it, and the staff Notification
 * Test page, which has to warn about it — a suppressed message is logged and
 * returned from as a success, so without the warning the page reports a green
 * send for a text that was never handed to the gateway.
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

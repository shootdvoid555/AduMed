<?php

namespace App\Support\Auth;

use Illuminate\Support\Str;

/**
 * Keyed pseudonyms for authentication logs, so a log line can be correlated
 * with others for the same account or IP without carrying the email, patient
 * number or address itself. A plain hash would not do: student and employee
 * numbers are short sequential ranges and emails follow a known pattern, so
 * anyone with the logs could hash every candidate and reverse it. HMAC under
 * APP_KEY means only someone holding the key can do that.
 *
 * Each kind of value has its own domain (accounts per guard, IPs), so the
 * same string never yields comparable pseudonyms across kinds, and none of
 * them match EmailHash's lookup values.
 *
 * Key rotation: rotating APP_KEY changes every pseudonym, so log lines from
 * before and after the rotation can no longer be linked to each other. The
 * key itself is never logged.
 */
class AuthLogPseudonym
{
    /** 32 hex characters, 128 bits: enough to never collide in practice. */
    private const LENGTH = 32;

    /** Emails are trimmed and lowercased; patient numbers just trimmed. */
    public static function account(string $guard, string $identifier): string
    {
        return self::hmac("auth-account:{$guard}", Str::lower(trim($identifier)));
    }

    public static function ip(string $ip): string
    {
        return self::hmac('auth-ip', trim($ip));
    }

    private static function hmac(string $domain, string $value): string
    {
        return substr(hash_hmac('sha256', "{$domain}|{$value}", self::key()), 0, self::LENGTH);
    }

    private static function key(): string
    {
        $key = (string) config('app.key');

        return str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;
    }
}

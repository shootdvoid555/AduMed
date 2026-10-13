<?php

namespace App\Support;

/**
 * Deterministic, keyed lookup hash for an encrypted email address.
 *
 * `users`/`students`/`employees`.email is encrypted at rest (see
 * App\Casts\EmailCast), so it can no longer be compared with `=` or
 * `unique:` directly — Laravel's `encrypted` cipher uses a random IV per
 * call, so encrypting the same plaintext twice never produces the same
 * ciphertext. Every place that used to do `where('email', $value)` or
 * `Rule::unique('table', 'email')` instead compares against this hash.
 *
 * Keyed with APP_KEY rather than a separate secret: it's already the
 * trust boundary for every encrypted column in this app, and introducing
 * a second secret purely for this hash would be an extra thing to manage
 * without changing who can derive it (anyone who can decrypt the email
 * columns already holds APP_KEY).
 *
 * Normalization is deliberately trim-only, not lowercased: no existing
 * `where('email', ...)` lookup in this codebase lowercases first (the one
 * `Str::lower()` found on email anywhere is for the login throttle-key
 * bucket, not the actual credential match), so matching is, and remains,
 * case-sensitive. Hashing a normalized-differently value here would silently
 * change which rows count as "the same email" compared to today.
 */
class EmailHash
{
    /**
     * The lookup hash for a normalized email, or null for a blank/absent one.
     * Treats '' the same as null — an empty string is not a meaningful email,
     * and hashing it would make every blank-email row collide under the same
     * email_hash value.
     */
    public static function hash(?string $email): ?string
    {
        $trimmed = trim((string) $email);

        if ($trimmed === '') {
            return null;
        }

        return hash_hmac('sha256', $trimmed, (string) config('app.key'));
    }
}

<?php

namespace App\Support\Auth;

use Closure;
use Illuminate\Validation\Rules\Password;

/**
 * The one password policy for staff and patients, registered as
 * Password::defaults() in AppServiceProvider. Every flow that sets a
 * password validates with ['required', 'string', Password::defaults(),
 * 'confirmed'] so the flows cannot drift apart.
 */
class PasswordPolicy
{
    public const MIN_LENGTH = 8;

    /**
     * Bcrypt only reads the first 72 bytes of its input; PHP's password_hash()
     * drops the rest without an error. Bytes, not characters: "é" is 2 bytes
     * in UTF-8 and most emoji are 4, so `max:72` alone would let a multibyte
     * password through and have its tail ignored.
     */
    public const MAX_BYTES = 72;

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->rules([self::maxBytes(...)])
            // Fails open when the Pwned Passwords API is unreachable; see
            // PwnedPasswordsVerifier.
            ->uncompromised();
    }

    private static function maxBytes(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > self::MAX_BYTES) {
            $fail('The :attribute is too long. Use a shorter password: at most 72 characters, fewer if it uses accented letters or emoji.');
        }
    }
}

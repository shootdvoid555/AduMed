<?php

namespace App\Casts;

use App\Support\PhoneNumber;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Normalizes phone numbers on write (same rule as PhoneNumberCast) and
 * encrypts the normalized value at rest.
 *
 * Unlike EmailCast, no lookup hash sidecar is needed: phone is never
 * searched (no LIKE), sorted (no ORDER BY), or uniqueness-checked
 * (no Rule::unique, no DB unique index) anywhere in the codebase — a plain
 * encrypted cast has no functional cost here.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class EncryptedPhoneCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::decryptString($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // An unparseable number is kept verbatim rather than dropped, same
        // rationale as PhoneNumberCast: a typo'd number is still the
        // clinic's only way to reach that patient.
        $normalized = PhoneNumber::normalize((string) $value) ?? (string) $value;

        return Crypt::encryptString($normalized);
    }
}

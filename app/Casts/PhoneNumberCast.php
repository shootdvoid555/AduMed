<?php

namespace App\Casts;

use App\Support\PhoneNumber;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Normalizes phone numbers on write so the database can never hold an
 * un-normalized value, whatever the write path (form request, seeder,
 * tinker, import). Reads pass through untouched so pre-backfill rows
 * still render.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class PhoneNumberCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // An unparseable number is kept verbatim rather than dropped: a typo'd
        // number is still the clinic's only way to reach that patient, and the
        // PhilippineMobileNumber rule is what keeps typos out at the edge.
        return PhoneNumber::normalize((string) $value) ?? (string) $value;
    }
}

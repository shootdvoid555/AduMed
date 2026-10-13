<?php

namespace App\Casts;

use App\Support\EmailHash;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts `email` at rest and keeps `email_hash` — a deterministic keyed
 * hash of the normalized value (see App\Support\EmailHash) — in sync on the
 * same write, so exact-match lookups and uniqueness checks can run against
 * email_hash without ever touching the encrypted column.
 *
 * set() returning an array is a supported Eloquent custom-cast mechanic
 * (Illuminate\Database\Eloquent\Concerns\HasAttributes::setClassCastableAttribute
 * merges whatever key/value pairs it returns into the model's attributes),
 * used here to update both columns from one assignment to $model->email.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class EmailCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::decryptString($value);
    }

    /**
     * @return array{email: string|null, email_hash: string|null}
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $trimmed = $value === null ? null : trim((string) $value);

        if ($trimmed === null || $trimmed === '') {
            return ['email' => null, 'email_hash' => null];
        }

        return [
            'email' => Crypt::encryptString($trimmed),
            'email_hash' => EmailHash::hash($trimmed),
        ];
    }
}

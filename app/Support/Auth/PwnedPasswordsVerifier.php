<?php

namespace App\Support\Auth;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\NotPwnedVerifier;

/**
 * Laravel's Pwned Passwords check (k-anonymity: only the first 5 characters
 * of the password's SHA-1 leave the server), with two changes:
 *
 * - A short timeout instead of the stock 30 seconds, so an outage delays a
 *   password change by seconds rather than stalling the request.
 * - An outage is logged as a bare warning. The stock verifier report()s the
 *   exception, whose message carries the request URL and so the hash prefix.
 *
 * Either way the check fails open: if the API cannot be reached the password
 * is treated as not compromised, so an outage never blocks a reset.
 */
class PwnedPasswordsVerifier extends NotPwnedVerifier
{
    public const TIMEOUT_SECONDS = 3;

    protected function search($hashPrefix): Collection
    {
        try {
            $response = $this->factory->withHeaders(['Add-Padding' => true])
                ->timeout($this->timeout)
                ->get('https://api.pwnedpasswords.com/range/'.$hashPrefix);
        } catch (Exception $e) {
            Log::warning('Pwned Passwords check skipped: service unreachable.', ['exception' => $e::class]);

            return new Collection;
        }

        if (! $response->successful()) {
            Log::warning('Pwned Passwords check skipped: unexpected response.', ['status' => $response->status()]);

            return new Collection;
        }

        return str($response->body())->trim()->explode("\n")
            ->filter(fn ($line) => str_contains($line, ':'));
    }
}

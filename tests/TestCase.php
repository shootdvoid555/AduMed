<?php

namespace Tests;

use App\Models\Employee;
use App\Models\Student;
use App\Support\PrivacyPolicy;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The password policy checks Pwned Passwords over HTTP. No test should
     * reach the real API, so every password counts as not compromised unless
     * a test swaps the verifier back in (see PasswordPolicyTest).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
        {
            public function verify($data)
            {
                return true;
            }
        });
    }

    /**
     * actingAs() stands for "this user has just signed in", but unlike a real
     * login it keeps the previous user's session data. AuthenticateSession
     * stores the password hash a session was signed in under, so switching
     * users on one guard within a test would look like a changed password
     * and sign the new user out. Drop that one stale key, as a real login's
     * fresh session would; everything else in the session is kept.
     */
    public function be(UserContract $user, $guard = null)
    {
        $guardName = $guard ?? $this->app['auth']->getDefaultDriver();
        $current = $this->app['auth']->guard($guardName)->user();

        if ($current?->getAuthIdentifier() !== $user->getAuthIdentifier() && $this->app->bound('session.store')) {
            $this->app['session.store']->forget('password_hash_'.$guardName);
        }

        // Every other feature test treats "signed in" as "fully onboarded",
        // predating the privacy consent gate. Record consent for an
        // already-activated patient automatically so the gate stays an
        // opt-out concern for the handful of tests that exercise it
        // directly (they can delete the PrivacyConsent row after acting as
        // the patient), rather than an opt-in chore for every other test.
        if (($user instanceof Student || $user instanceof Employee) && ! $user->must_change_password) {
            PrivacyPolicy::record($user, null);
        }

        return parent::be($user, $guard);
    }
}

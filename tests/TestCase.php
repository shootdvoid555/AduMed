<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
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

        return parent::be($user, $guard);
    }
}

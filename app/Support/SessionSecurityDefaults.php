<?php

namespace App\Support;

/**
 * Single source of truth for config/session.php's secure/encrypt defaults,
 * so it can be unit tested directly instead of only through a booted app
 * (where APP_ENV is read once at config-load time and can't be re-evaluated
 * in-process).
 */
class SessionSecurityDefaults
{
    public static function secureByDefault(?string $appEnv): bool
    {
        return ! in_array($appEnv, ['local', 'testing'], true);
    }
}

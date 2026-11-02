<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Failed-login counter per client IP, alongside each login form's own
 * account|ip key. The account key alone resets with every new identifier, so
 * one IP could spray a password across many accounts (sequential student and
 * employee numbers make that easy); this bounds it.
 *
 * Only failures count, so many people signing in behind one campus NAT don't
 * share a budget for successful logins. It is never cleared on success:
 * otherwise signing in to one known account would reset the spray count.
 * The IP is $request->ip(), which NormalizeClientIp resolves from
 * CF-Connecting-IP only.
 *
 * Patient and staff have separate buckets, so a patient-side spray cannot
 * lock staff on the same network out.
 */
class LoginIpThrottle
{
    public const PATIENT = 'patient';

    public const STAFF = 'staff';

    /** Maximum failures per IP within the decay window. */
    private const MAX_ATTEMPTS = [
        self::PATIENT => 50,
        self::STAFF => 20,
    ];

    public const DECAY_SECONDS = 600;

    public static function key(string $scope, string $ip): string
    {
        return "login-ip:{$scope}|{$ip}";
    }

    public static function tooManyAttempts(string $scope, string $ip): bool
    {
        return RateLimiter::tooManyAttempts(self::key($scope, $ip), self::MAX_ATTEMPTS[$scope]);
    }

    /** The window starts at the first failure and is not extended by later ones. */
    public static function hit(string $scope, string $ip): void
    {
        RateLimiter::hit(self::key($scope, $ip), self::DECAY_SECONDS);
    }

    public static function availableIn(string $scope, string $ip): int
    {
        return RateLimiter::availableIn(self::key($scope, $ip));
    }
}

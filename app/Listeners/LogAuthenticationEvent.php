<?php

namespace App\Listeners;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\PatientAuth\PatientLoginRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\Audit;
use App\Support\Auth\AuthLogPseudonym;
use App\Support\Auth\LoginIpThrottle;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Security logging for sign-in, sign-out and lockouts (OWASP assessment F-03).
 *
 * Structured log lines carry only fixed fields: event, guard, and keyed
 * pseudonyms of the account and IP (AuthLogPseudonym) — never credentials,
 * raw identifiers or addresses. Only staff sign-in and explicit staff
 * sign-out also get an audit_logs row; patient sign-ins and every failure
 * stay in the application log, since failures are attacker-driven volume
 * (already bounded per IP by LoginIpThrottle, as a blocked attempt never
 * reaches the guard and so fires no Failed event).
 *
 * Best effort: any error is reported and swallowed, never breaking sign-in.
 *
 * Registered by Laravel's listener discovery from handle()'s type hints; an
 * explicit $events->listen() as well would run it twice per event.
 */
class LogAuthenticationEvent
{
    /** Same per-account limit LoginRequest and PatientLoginRequest enforce. */
    private const ACCOUNT_MAX_ATTEMPTS = 5;

    /** Routes whose own logout() call replaces one session with another. */
    private const REPLACING_ROUTES = ['patient.login.store', 'patient.activate.store'];

    private const EXPLICIT_ROUTES = ['logout', 'patient.logout', 'profile.destroy'];

    public function handle(Login|Failed|Logout|Lockout $event): void
    {
        try {
            match (true) {
                $event instanceof Login => $this->login($event),
                $event instanceof Failed => $this->failed($event),
                $event instanceof Logout => $this->logout($event),
                $event instanceof Lockout => $this->lockout($event),
            };
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function login(Login $event): void
    {
        Log::info('Authentication succeeded.', $this->context('login.succeeded', $event->guard, $this->identifier($event->user)));

        if ($this->isStaff($event->user)) {
            // The guard only holds the user after this event, so the actor is passed in.
            Audit::record(AuditLog::AUTH_LOGIN, null, ['guard' => $event->guard], null, $event->user);
        }
    }

    private function failed(Failed $event): void
    {
        // The submitted identifier, never $event->credentials (it holds the
        // password) and never whether $event->user matched an account, so a
        // real and an unknown account produce identical lines.
        $field = $event->guard === 'web' ? 'email' : 'id_number';

        Log::info('Authentication failed.', $this->context('login.failed', $event->guard, (string) request()->input($field)));
    }

    private function logout(Logout $event): void
    {
        // Login controllers clear the other guards before signing in; with
        // nobody signed in there, that is not a sign-out.
        if ($event->user === null) {
            return;
        }

        $reason = $this->logoutReason(request());

        Log::info('Signed out.', [
            ...$this->context('logout', $event->guard, $this->identifier($event->user)),
            'reason' => $reason,
        ]);

        if ($reason === 'explicit' && $this->isStaff($event->user)) {
            Audit::record(AuditLog::AUTH_LOGOUT, null, ['guard' => $event->guard], null, $event->user);
        }
    }

    private function lockout(Lockout $event): void
    {
        $request = $event->request;

        [$guard, $identifier, $scope] = match (true) {
            $request instanceof LoginRequest => ['web', (string) $request->input('email'), LoginIpThrottle::STAFF],
            $request instanceof PatientLoginRequest => [$request->guardName(), (string) $request->input('id_number'), LoginIpThrottle::PATIENT],
            default => [null, null, null],
        };

        if ($guard === null) {
            return;
        }

        $ip = (string) $request->ip();

        if (RateLimiter::tooManyAttempts($request->throttleKey(), self::ACCOUNT_MAX_ATTEMPTS)) {
            $account = AuthLogPseudonym::account($guard, $identifier);
            $this->warnOncePerWindow('account', $account, RateLimiter::availableIn($request->throttleKey()), [
                'event' => 'login.locked_out',
                'guard' => $guard,
                'limit' => 'account',
                'account' => $account,
            ]);
        }

        if (LoginIpThrottle::tooManyAttempts($scope, $ip)) {
            $ipPseudonym = AuthLogPseudonym::ip($ip);
            $this->warnOncePerWindow("ip:{$scope}", $ipPseudonym, LoginIpThrottle::availableIn($scope, $ip), [
                'event' => 'login.locked_out',
                'guard' => $guard,
                'limit' => 'ip',
                'ip' => $ipPseudonym,
            ]);
        }
    }

    /**
     * Every blocked request fires Lockout; only the first in a window is
     * logged. Cache::add never overwrites, so later blocked requests neither
     * log again nor extend the window.
     *
     * @param  array<string, mixed>  $context
     */
    private function warnOncePerWindow(string $limit, string $pseudonym, int $retryAfter, array $context): void
    {
        if (Cache::add("auth-lockout-logged:{$limit}:{$pseudonym}", true, max($retryAfter, 1))) {
            Log::warning('Authentication locked out.', [...$context, 'retry_after_s' => $retryAfter]);
        }
    }

    private function logoutReason(Request $request): string
    {
        if ($request->routeIs(...self::EXPLICIT_ROUTES)) {
            return 'explicit';
        }

        // Staff POST /login has no route name (only the GET does).
        if ($request->routeIs(...self::REPLACING_ROUTES) || ($request->isMethod('post') && $request->is('login'))) {
            return 'replaced';
        }

        // The only other callers are EnsureStaffIsActive and
        // EnsurePatientIsActive, ending a deactivated account's session.
        return 'forced';
    }

    /** @return array<string, string> */
    private function context(string $event, string $guard, string $identifier): array
    {
        return [
            'event' => $event,
            'guard' => $guard,
            'account' => AuthLogPseudonym::account($guard, $identifier),
            'ip' => AuthLogPseudonym::ip((string) request()->ip()),
        ];
    }

    /** Staff sign in by email; patients by their student or employee number (the primary key). */
    private function identifier(Authenticatable $user): string
    {
        return $user instanceof User ? (string) $user->email : (string) $user->getAuthIdentifier();
    }

    private function isStaff(Authenticatable $user): bool
    {
        return $user instanceof User && $user->clinicStaff !== null;
    }
}

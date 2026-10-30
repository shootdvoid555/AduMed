<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Patient counterpart to EnsureStaffIsActive: ends a student or employee
 * session once staff deactivate the account, on every web request. The
 * session guard re-reads the patient row by id each request, so is_active is
 * the current database value, never something cached in the session.
 *
 * Only the student and employee guards are touched — staff sessions are
 * unaffected.
 */
class EnsurePatientIsActive
{
    private const GUARDS = ['student', 'employee'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::GUARDS as $guard) {
            if (Auth::guard($guard)->user()?->is_active !== false) {
                continue;
            }

            Auth::guard($guard)->logout();

            // A staff login sharing this session is someone else's access,
            // so keep it and just rotate the id; otherwise drop everything,
            // as a normal patient logout does.
            if (Auth::guard('web')->check()) {
                $request->session()->migrate(true);
            } else {
                $request->session()->invalidate();
            }
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('patient.login');
        }

        return $next($request);
    }
}

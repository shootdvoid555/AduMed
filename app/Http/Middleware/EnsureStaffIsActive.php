<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a clinic staff session the moment its account is deactivated, on every
 * web request, so the check doesn't depend on the session driver or on every
 * route carrying `permission:` middleware (/profile, /password, etc. don't).
 * StaffManagementController also deletes database session rows on
 * deactivation; this is the guarantee for any session that slipped past that.
 *
 * Only the web (staff) guard is touched — patient guards are unaffected.
 */
class EnsureStaffIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && $user->clinicStaff?->is_active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        return $next($request);
    }
}

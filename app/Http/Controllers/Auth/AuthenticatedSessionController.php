<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Rbac\PermissionResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // Log out student guard and invalidate session before authenticating as employee
        \Illuminate\Support\Facades\Auth::guard('student')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->authenticate();
        $request->session()->regenerate();

        // Not every role has the "overview" permission /dashboard requires
        // (physicians and dentists don't) — land on the first page the
        // staff member's actual permissions grant, per
        // PermissionResolver::landingRouteName(), rather than a hardcoded
        // route('dashboard') that would 403 them the instant they log in.
        $staff = $request->user()?->clinicStaff;
        $landingRoute = app(PermissionResolver::class)->landingRouteName($staff);

        return redirect()->intended(route($landingRoute, absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        // After invalidate(): the flag lives in the new session. See
        // PreventAuthenticatedPageCaching.
        Inertia::clearHistory();

        return redirect('/');
    }
}

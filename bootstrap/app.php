<?php

use App\Services\Rbac\PermissionResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\TrackClinicStaffActivity::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('student') || $request->is('student/*') || $request->is('employee') || $request->is('employee/*')) {
                return route('patient.login');
            }

            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request): string {
            if (Auth::guard('student')->check()) {
                return route('student.appointments.index');
            }

            if (Auth::guard('employee')->check()) {
                return route('employee.appointments.index');
            }

            // Not every staff role has the "overview" permission /dashboard
            // requires (physicians and dentists don't) — land each role on
            // the first page its actual permissions grant.
            $staff = Auth::guard('web')->user()?->clinicStaff;
            $landingRoute = app(PermissionResolver::class)->landingRouteName($staff);

            return route($landingRoute);
        });

        $middleware->alias([
            'profile.complete' => \App\Http\Middleware\EnsureProfileIsComplete::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

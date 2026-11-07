<?php

use App\Http\Middleware\NormalizeClientIp;
use App\Services\Rbac\PermissionResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the immediate peer (Render's load balancer) is trusted, and only
        // for the client IP and scheme. Forwarded host/prefix are never
        // trusted, so request-built URLs use the real Host header. The client
        // IP itself comes from CF-Connecting-IP — see NormalizeClientIp, which
        // must run before TrustProxies.
        $middleware->prepend(NormalizeClientIp::class);
        $middleware->trustProxies(
            at: 'REMOTE_ADDR',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PORT,
        );

        $middleware->append(\App\Http\Middleware\ForceHttps::class);
        $middleware->append(\App\Http\Middleware\AddSecurityHeaders::class);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureStaffIsActive::class,
            \App\Http\Middleware\EnsurePatientIsActive::class,
            // Ends every other session of an account once its password
            // changes (any of the four reset paths): each session carries the
            // password hash it was signed in under, and a mismatch logs it
            // out on its next request. Works for every session driver and
            // for the staff and both patient guards — Laravel's middleware
            // priority runs it after `auth:<guard>` picks the guard.
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\TrackClinicStaffActivity::class,
            \App\Http\Middleware\PreventAuthenticatedPageCaching::class,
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
            'privacy.consent' => \App\Http\Middleware\EnsurePrivacyConsent::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Checked directly rather than via hasDebugModeEnabled(): this must
        // hold even if APP_DEBUG is accidentally true outside local/testing,
        // since that's exactly the gap that let a raw QueryException (e.g.
        // StudentAppointmentController's rethrow for an unrecognized
        // constraint violation) reach the client with a full stack trace.
        $exceptions->render(function (QueryException $e, Request $request) {
            if (app()->environment('local', 'testing')) {
                return null;
            }

            report($e);

            $message = 'Something went wrong. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : response($message, 500);
        });

        // Branded error page for browser requests. Debug mode keeps the
        // framework's detailed page; only the status code reaches the client.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if (config('app.debug')
                || $request->expectsJson()
                || ! in_array($status, [403, 404, 419, 500, 503], true)) {
                return $response;
            }

            try {
                return Inertia::render('Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            } catch (Throwable) {
                return $response;
            }
        });
    })->create();

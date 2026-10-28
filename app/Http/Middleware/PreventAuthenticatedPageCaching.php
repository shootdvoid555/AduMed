<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Without this, the browser's back-forward cache can resurrect an
 * authenticated page (e.g. the account page) straight from memory after the
 * user logs out and presses Back, showing stale "still signed in" content
 * until the next real request hits the server and gets redirected to login.
 * Cache-Control: no-store on every authenticated response is what makes a
 * page ineligible for the back-forward cache in the first place.
 */
class PreventAuthenticatedPageCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Auth::guard('web')->check() || Auth::guard('student')->check() || Auth::guard('employee')->check()) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}

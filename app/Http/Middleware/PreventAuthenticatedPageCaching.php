<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Without this, the browser's back-forward cache can resurrect an
 * authenticated page (e.g. the account page) straight from memory after the
 * user logs out and presses Back, showing stale "still signed in" content
 * until the next real request hits the server and gets redirected to login.
 * Cache-Control: no-store on every authenticated response is what makes a
 * page ineligible for the back-forward cache in the first place.
 *
 * Neither header nor bfcache covers Inertia's own history: logout is an XHR
 * visit, so Back is a same-document popstate that re-renders the previous
 * page from props stored in history.state, with no request at all. History
 * is encrypted while signed in, and the logout controllers call
 * Inertia::clearHistory(), which rotates the key — the old entries can no
 * longer be decrypted, so Inertia refetches them and the server redirects.
 */
class PreventAuthenticatedPageCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $authenticated = Auth::guard('web')->check() || Auth::guard('student')->check() || Auth::guard('employee')->check();

        // Must be set before the Inertia response is built downstream.
        if ($authenticated) {
            Inertia::encryptHistory();
        }

        $response = $next($request);

        if ($authenticated) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}

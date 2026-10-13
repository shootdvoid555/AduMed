<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirects plain HTTP requests to HTTPS outside local/testing. Relies on
 * Request::isSecure(), which already accounts for a trusted proxy's
 * X-Forwarded-Proto header via bootstrap/app.php's trustProxies() config —
 * URL::forceScheme() alone only changes generated links, it does not reject
 * or redirect an incoming insecure request.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        // Matches bootstrap/app.php's health: '/up' registration. A health
        // probe that reaches the app over plain HTTP (common when it bypasses
        // the TLS-terminating edge) must not get a 301 back — most probes
        // don't follow redirects and would mark the instance unhealthy.
        if ($request->is('up')) {
            return $next($request);
        }

        if (! $request->isSecure() && ! app()->environment('local', 'testing')) {
            return redirect('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}

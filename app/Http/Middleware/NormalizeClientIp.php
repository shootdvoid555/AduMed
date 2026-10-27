<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes CF-Connecting-IP the only source of the forwarded client IP.
 *
 * Render's edge (Cloudflare) *appends* to X-Forwarded-For, so its leftmost
 * entry is whatever the caller sent, and trusting it let anyone pick the IP
 * that login throttling and audit logs key on. Cloudflare instead overwrites
 * CF-Connecting-IP on every request to a public Render web service. This runs
 * before TrustProxies (prepended in bootstrap/app.php) and replaces the
 * forwarded chain with that single value.
 *
 * Missing or malformed header: the forwarded chain is dropped rather than
 * trusted, so $request->ip() falls back to the immediate peer (Render's load
 * balancer). Such requests share one throttle bucket — stricter, never looser.
 *
 * Trust boundary: this assumes the app is reachable only through Render's
 * edge, as for every Render web service. A client able to reach the container
 * directly could set this header itself; that cannot be checked from here
 * (the peer is Render's balancer, not Cloudflare) and is verified on preview.
 */
class NormalizeClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = trim((string) $request->headers->get('CF-Connecting-IP'));

        if (filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
            $request->headers->set('X-Forwarded-For', $clientIp);
        } else {
            $request->headers->remove('X-Forwarded-For');
        }

        return $next($request);
    }
}

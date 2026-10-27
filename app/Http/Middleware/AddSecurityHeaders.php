<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The nonce has to be generated before $next($request) — Ziggy's @routes
 * directive (resources/views/app.blade.php) renders inside that call and
 * needs the same value this middleware later puts in the CSP header, or the
 * inline script it emits gets blocked.
 *
 * style-src keeps 'unsafe-inline': Vue's :style/:class bindings compile to
 * inline style attributes, which is a real requirement, not a workaround.
 *
 * Shipped as Report-Only: the nonce wiring is only verified against the test
 * suite, not a real browser, so this does not yet enforce the policy.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);

        View::share('cspNonce', $nonce);
        // Every tag @vite renders gets this nonce too — most importantly the
        // inline asset-prefetch script (Vite::prefetch in AppServiceProvider),
        // which otherwise goes out without one. Set per request, so the shared
        // Vite instance never carries a previous request's nonce.
        Vite::useCspNonce($nonce);

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Content-Security-Policy-Report-Only', $this->contentSecurityPolicy($nonce));

        if (app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $scriptSrc = "'self' 'nonce-{$nonce}'";
        $connectSrc = "'self'";

        if (app()->environment('local', 'testing')) {
            $scriptSrc .= " 'unsafe-eval'";
            $connectSrc .= ' ws: wss:';
        }

        // The landing page's video/logo/photo assets are served from this
        // public Supabase Storage bucket (see resources/js/content/contact.ts).
        $supabaseStorage = 'https://lldtryyethchgngxmpyx.supabase.co';

        $directives = [
            "default-src 'self'",
            "script-src {$scriptSrc}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "font-src 'self' https://fonts.bunny.net",
            "img-src 'self' data: {$supabaseStorage}",
            "media-src 'self' {$supabaseStorage}",
            "connect-src {$connectSrc}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        return implode('; ', $directives);
    }
}

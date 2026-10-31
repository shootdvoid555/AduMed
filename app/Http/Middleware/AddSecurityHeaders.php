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
 * Enforced in production only. Local and testing stay Report-Only: local runs
 * the Vite dev server (127.0.0.1:5173), which this policy does not allow.
 *
 * Framing is denied everywhere except the APE document downloads, which the
 * preview modal (ApeFilePreviewModal.vue) loads in a same-origin iframe.
 */
class AddSecurityHeaders
{
    private const SAME_ORIGIN_FRAMEABLE_ROUTES = [
        'ape.compliance.documents.download',
        'student.ape.compliance.document.download',
        'employee.ape.compliance.document.download',
    ];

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

        // Checked after $next: the route is only resolved once routing has run.
        $sameOriginFraming = $request->routeIs(...self::SAME_ORIGIN_FRAMEABLE_ROUTES);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', $sameOriginFraming ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $cspHeader = app()->environment('production')
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';
        $response->headers->set($cspHeader, $this->contentSecurityPolicy($nonce, $sameOriginFraming));

        if (app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce, bool $sameOriginFraming): string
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
            // blob: is for report printing (ExportMenu.vue loads the fetched
            // PDF into a hidden iframe through an object URL).
            "frame-src 'self' blob:",
            "object-src 'none'",
            $sameOriginFraming ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        return implode('; ', $directives);
    }
}

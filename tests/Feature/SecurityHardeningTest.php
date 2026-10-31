<?php

use Illuminate\Testing\TestResponse;

it('sets the baseline security headers on every response', function () {
    $this->get(route('login'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy-Report-Only');
});

it('stays report-only and adds the frame-src and object-src directives', function () {
    $response = $this->get(route('login'))->assertHeaderMissing('Content-Security-Policy');
    $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');

    expect($policy)->toContain("frame-src 'self' blob:")
        ->toContain("object-src 'none'")
        ->toContain("style-src 'self' 'unsafe-inline' https://fonts.bunny.net");
});

it('denies all framing on ordinary pages, with one consistent header of each kind', function () {
    $response = $this->get(route('login'));

    expect($response->headers->all('X-Frame-Options'))->toBe(['DENY'])
        ->and($response->headers->all('Content-Security-Policy-Report-Only'))->toHaveCount(1);

    preg_match_all('/frame-ancestors [^;]+/', (string) $response->headers->get('Content-Security-Policy-Report-Only'), $matches);
    expect($matches[0])->toBe(["frame-ancestors 'none'"]);
});

it('enforces the CSP in production, with no report-only copy and no dev-only sources', function () {
    app()->detectEnvironment(fn () => 'production');

    $response = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get(route('login'))
        ->assertOk()
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    expect($response->headers->all('Content-Security-Policy'))->toHaveCount(1)
        ->and($response->headers->all('X-Frame-Options'))->toBe(['DENY']);

    $policy = (string) $response->headers->get('Content-Security-Policy');
    expect($policy)->toContain("frame-src 'self' blob:")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        ->not->toContain('unsafe-eval')
        ->not->toContain('ws:');

    // Every inline script still carries the nonce the enforced header allows.
    preg_match("/script-src [^;]*'nonce-([^']+)'/", $policy, $nonce);
    preg_match_all('#<script\b(?![^>]*\bsrc\s*=)([^>]*)>#', $response->getContent(), $scripts);
    expect($nonce[1] ?? '')->not->toBe('')
        ->and($scripts[1])->not->toBeEmpty();
    foreach ($scripts[1] as $attributes) {
        expect($attributes)->toContain('nonce="'.$nonce[1].'"');
    }
});

it('keeps the CSP report-only in local, never enforcing', function () {
    app()->detectEnvironment(fn () => 'local');

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertHeaderMissing('Content-Security-Policy');

    expect($response->headers->all('Content-Security-Policy-Report-Only'))->toHaveCount(1)
        ->and((string) $response->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain("frame-src 'self' blob:")
        ->toContain("object-src 'none'");
});

/**
 * The script-src nonce from the report-only CSP header, plus every inline
 * <script> (no src attribute) in the body with the nonce it carries, if any.
 *
 * @return array{0: string, 1: list<array{nonce: ?string, body: string}>}
 */
function cspNonceAndInlineScripts(TestResponse $response): array
{
    preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy-Report-Only'), $header);

    preg_match_all('#<script\b([^>]*)>(.*?)</script>#s', $response->getContent(), $matches, PREG_SET_ORDER);

    $inline = [];
    foreach ($matches as [, $attributes, $body]) {
        if (preg_match('/\bsrc\s*=/', $attributes)) {
            continue; // external scripts are covered by script-src 'self', not the nonce
        }
        preg_match('/\bnonce="([^"]*)"/', $attributes, $nonce);
        $inline[] = ['nonce' => $nonce[1] ?? null, 'body' => $body];
    }

    return [$header[1] ?? '', $inline];
}

it('gives every inline script, including the Vite prefetch script, the CSP nonce', function () {
    $response = $this->get(route('login'))->assertOk();

    // Still report-only: this change must not start enforcing the policy.
    $response->assertHeader('Content-Security-Policy-Report-Only')
        ->assertHeaderMissing('Content-Security-Policy');

    [$nonce, $scripts] = cspNonceAndInlineScripts($response);

    expect($nonce)->not->toBe('')
        ->and($scripts)->not->toBeEmpty();

    foreach ($scripts as $script) {
        expect($script['nonce'])->toBe($nonce);
    }

    // The inline script Vite::prefetch() emits (it builds <link> elements),
    // which used to render without a nonce.
    expect(collect($scripts)->contains(fn ($script) => str_contains($script['body'], "createElement('link')")))
        ->toBeTrue();
});

it('uses each request\'s own nonce, not one left over from an earlier request', function () {
    [$first, $firstScripts] = cspNonceAndInlineScripts($this->get(route('login')));
    [$second, $secondScripts] = cspNonceAndInlineScripts($this->get(route('login')));

    expect($first)->not->toBe($second);

    foreach ($firstScripts as $script) {
        expect($script['nonce'])->toBe($first);
    }
    foreach ($secondScripts as $script) {
        expect($script['nonce'])->toBe($second);
    }
});

it('does not send HSTS outside production', function () {
    $this->get(route('login'))
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('does not redirect plain HTTP in local/testing', function () {
    $this->get(route('login'))->assertOk();
});

it('redirects an insecure request to HTTPS outside local/testing', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get(route('login'))
        ->assertRedirect('https://localhost'.route('login', [], false));
});

/**
 * Proves the app code correctly trusts a forwarded scheme header given the
 * trustProxies(at: 'REMOTE_ADDR') config — it does NOT prove the real
 * production edge actually strips/sets this header safely. That trust
 * boundary (is the app ever reachable except through the trusted edge?) has
 * to be verified against the actual deployment topology, not a test request.
 */
it('does not redirect a request already identified as HTTPS via the trusted forwarded-proto header', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get(route('login'))
        ->assertOk()
        ->assertHeaderMissing('Location');
});

it('never redirects the health check, even outside local/testing', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('/up')
        ->assertOk()
        ->assertHeaderMissing('Location');
});

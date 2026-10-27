<?php

it('sets the baseline security headers on every response', function () {
    $this->get(route('login'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy-Report-Only');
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

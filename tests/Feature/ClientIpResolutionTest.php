<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/**
 * Proves how the app resolves the client IP, scheme and host from forwarded
 * headers (NormalizeClientIp + trustProxies(at: 'REMOTE_ADDR')). It does NOT
 * prove Render's edge sets CF-Connecting-IP or that the container is
 * unreachable except through that edge — those are verified on a preview
 * deploy.
 */
beforeEach(function () {
    Route::get('/__client-ip-probe', fn (Request $request) => [
        'ip' => $request->ip(),
        'host' => $request->getHost(),
        'url' => url('/'),
        'secure' => $request->isSecure(),
    ]);
});

const CLIENT_IP_TEST_PEER = '10.0.0.5';
const CLIENT_IP_TEST_CLIENT = '203.0.113.9';
const CLIENT_IP_TEST_FORGED = '198.51.100.77';

function clientIpProbe($test, array $headers)
{
    return $test->withServerVariables(['REMOTE_ADDR' => CLIENT_IP_TEST_PEER])
        ->withHeaders($headers)
        ->get('/__client-ip-probe');
}

it('uses CF-Connecting-IP over a forged X-Forwarded-For chain', function () {
    clientIpProbe($this, [
        'CF-Connecting-IP' => CLIENT_IP_TEST_CLIENT,
        'X-Forwarded-For' => CLIENT_IP_TEST_FORGED.', '.CLIENT_IP_TEST_CLIENT,
    ])->assertJsonPath('ip', CLIENT_IP_TEST_CLIENT);
});

it('accepts an IPv6 CF-Connecting-IP', function () {
    clientIpProbe($this, ['CF-Connecting-IP' => '2001:db8::1'])->assertJsonPath('ip', '2001:db8::1');
});

it('falls back to the immediate peer, not the forwarded chain, when CF-Connecting-IP is invalid', function (string $value) {
    clientIpProbe($this, [
        'CF-Connecting-IP' => $value,
        'X-Forwarded-For' => CLIENT_IP_TEST_FORGED,
    ])->assertJsonPath('ip', CLIENT_IP_TEST_PEER);
})->with(['not-an-ip', '203.0.113.9, 198.51.100.77', '999.1.1.1', '']);

it('falls back to the immediate peer, not the forwarded chain, when CF-Connecting-IP is missing', function () {
    clientIpProbe($this, ['X-Forwarded-For' => CLIENT_IP_TEST_FORGED])->assertJsonPath('ip', CLIENT_IP_TEST_PEER);
});

it('ignores forwarded host and prefix headers', function () {
    clientIpProbe($this, [
        'X-Forwarded-Host' => 'evil.example',
        'X-Forwarded-Prefix' => '/evil',
    ])->assertJsonPath('host', 'localhost')
        ->assertJsonPath('url', 'http://localhost');
});

it('detects HTTPS from the peer-supplied forwarded proto', function () {
    clientIpProbe($this, ['X-Forwarded-Proto' => 'https'])->assertJsonPath('secure', true);
});

it('treats a request without forwarded proto as plain HTTP', function () {
    clientIpProbe($this, [])->assertJsonPath('secure', false);
});

it('still redirects plain HTTP to HTTPS in production and leaves /up alone', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->withServerVariables(['REMOTE_ADDR' => CLIENT_IP_TEST_PEER])
        ->withHeaders(['X-Forwarded-Host' => 'evil.example'])
        ->get(route('login'))
        ->assertRedirect('https://localhost'.route('login', [], false));

    $this->get('/up')->assertOk()->assertHeaderMissing('Location');
});

it('keys staff login throttling on the normalized client IP', function () {
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => CLIENT_IP_TEST_PEER])
            ->withHeaders(['CF-Connecting-IP' => CLIENT_IP_TEST_CLIENT, 'X-Forwarded-For' => "198.51.100.{$i}"])
            ->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
    }

    expect(RateLimiter::attempts('nobody@example.com|'.CLIENT_IP_TEST_CLIENT))->toBe(5);

    $this->withServerVariables(['REMOTE_ADDR' => CLIENT_IP_TEST_PEER])
        ->withHeaders(['CF-Connecting-IP' => CLIENT_IP_TEST_CLIENT, 'X-Forwarded-For' => '198.51.100.99'])
        ->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    // The sixth attempt was refused by the limiter before it could count.
    expect(RateLimiter::tooManyAttempts('nobody@example.com|'.CLIENT_IP_TEST_CLIENT, 5))->toBeTrue()
        ->and(RateLimiter::attempts('nobody@example.com|'.CLIENT_IP_TEST_CLIENT))->toBe(5);
});

it('keys patient login throttling on the normalized client IP', function () {
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => CLIENT_IP_TEST_PEER])
            ->withHeaders(['CF-Connecting-IP' => CLIENT_IP_TEST_CLIENT, 'X-Forwarded-For' => "198.51.100.{$i}"])
            ->post('/patient/login', ['id_number' => '202699999', 'password' => 'wrong-password']);
    }

    expect(RateLimiter::attempts('202699999|'.CLIENT_IP_TEST_CLIENT))->toBe(5);
});

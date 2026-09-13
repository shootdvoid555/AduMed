<?php

use App\Services\Sms\SemaphoreSmsProvider;
use App\Services\Sms\SmsDeliveryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const SEMAPHORE_URL = 'https://api.semaphore.co/api/v4/messages';

beforeEach(function () {
    config()->set('services.sms.api_key', 'test-key');
    config()->set('services.sms.sender_id', 'SEMAPHORE');
    config()->set('services.sms.allowlist', null);
});

function semaphoreSuccess(array $overrides = []): array
{
    return [array_merge([
        'message_id' => 1234567,
        'status' => 'Pending',
        'recipient' => '639171234567',
    ], $overrides)];
}

it('posts the message in the form Semaphore documents', function () {
    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(), 200)]);

    (new SemaphoreSmsProvider)->send('0917 123 4567', 'AduMed: test message');

    Http::assertSent(function ($request) {
        return $request->url() === SEMAPHORE_URL
            && $request['apikey'] === 'test-key'
            // 639XXXXXXXXX, not the 09… stored form.
            && $request['number'] === '639171234567'
            && $request['message'] === 'AduMed: test message'
            && $request['sendername'] === 'SEMAPHORE';
    });
});

/**
 * Semaphore answers 200 for failures too, so the status code proves nothing —
 * the body shape is what distinguishes success from failure.
 */
/**
 * An unregistered sender name is rejected outright, and this account has none
 * registered — so the parameter must be absent rather than guessed at.
 */
it('omits sendername entirely when none is configured', function () {
    config()->set('services.sms.sender_id', null);
    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(), 200)]);

    (new SemaphoreSmsProvider)->send('09171234567', 'test');

    Http::assertSent(fn ($request) => ! array_key_exists('sendername', $request->data()));
});

it('sends sendername once one is registered and configured', function () {
    config()->set('services.sms.sender_id', 'ADUMED');
    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(), 200)]);

    (new SemaphoreSmsProvider)->send('09171234567', 'test');

    Http::assertSent(fn ($request) => $request['sendername'] === 'ADUMED');
});

it('throws on a 200 carrying a field-error envelope', function () {
    Http::fake([SEMAPHORE_URL => Http::response(['number' => ['The number field is invalid.']], 200)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'number: The number field is invalid.');
});

it('throws on a 200 carrying an invalid apikey envelope', function () {
    Http::fake([SEMAPHORE_URL => Http::response(['apikey' => ['Invalid apikey.']], 200)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'apikey: Invalid apikey.');
});

it('throws when the gateway reports a failed message status', function () {
    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(['status' => 'Failed']), 200)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, "message status 'Failed'");
});

it('throws when the gateway queues nothing at all', function () {
    Http::fake([SEMAPHORE_URL => Http::response([], 200)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'queued no messages');
});

it('throws on a non-2xx response', function () {
    Http::fake([SEMAPHORE_URL => Http::response('upstream exploded', 500)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'HTTP 500');
});

/**
 * Semaphore throttles per source IP and stays tripped for minutes. On a shared
 * cloud IP that is a routine failure, and it must not read as a bad API key.
 */
it('names a 429 as rate limiting rather than a generic gateway error', function () {
    Http::fake([SEMAPHORE_URL => Http::response('Too Many Attempts.', 429)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'rate-limited this server');
});

it('carries the gateway response body into the error', function () {
    Http::fake([SEMAPHORE_URL => Http::response('<html><body>upstream exploded</body></html>', 500)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'upstream exploded');
});

it('says so plainly when the gateway returns an empty body', function () {
    Http::fake([SEMAPHORE_URL => Http::response('', 503)]);

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, '(empty response body)');
});

it('throws when the connection cannot be made', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

    expect(fn () => (new SemaphoreSmsProvider)->send('09171234567', 'test'))
        ->toThrow(SmsDeliveryException::class, 'connection failed');
});

it('sends nothing at all when the recipient is off the allowlist', function () {
    config()->set('services.sms.allowlist', '09991112222, 09993334444');

    Http::fake();

    (new SemaphoreSmsProvider)->send('09171234567', 'test');

    Http::assertNothingSent();
});

it('still sends to a number that is on the allowlist, in any format', function () {
    config()->set('services.sms.allowlist', '+63 917 123 4567');

    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(), 200)]);

    (new SemaphoreSmsProvider)->send('09171234567', 'test');

    Http::assertSentCount(1);
});

it('refuses to send to an unparseable number rather than throwing', function () {
    Http::fake();

    (new SemaphoreSmsProvider)->send('0281234567', 'test');

    Http::assertNothingSent();
});

it('truncates and warns past the single-segment budget', function () {
    Http::fake([SEMAPHORE_URL => Http::response(semaphoreSuccess(), 200)]);

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message): bool => str_contains($message, 'truncated'));
    Log::shouldReceive('info')->once();

    (new SemaphoreSmsProvider)->send('09171234567', str_repeat('a', 300));

    Http::assertSent(fn ($request): bool => strlen($request['message']) <= 158);
});

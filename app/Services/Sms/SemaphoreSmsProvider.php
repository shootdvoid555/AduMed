<?php

namespace App\Services\Sms;

use App\Support\PhoneNumber;
use App\Support\SmsAllowlist;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Semaphore (https://semaphore.co) — a Philippine SMS gateway, prepaid per credit.
 *
 * Two things about their API drive the shape of this class:
 *
 * 1. It answers HTTP 200 for failures as well as successes. An invalid API key,
 *    a malformed number and an empty credit balance all come back 200 with an
 *    error-shaped body, so the status code alone proves nothing.
 * 2. Billing is per 160 GSM-7 characters, and a single non-GSM character (a
 *    smart quote, an em-dash, an emoji) silently drops the segment size to 70.
 *    Message bodies are therefore kept to plain ASCII and truncated to 155.
 */
class SemaphoreSmsProvider implements SmsProvider
{
    private const ENDPOINT = 'https://api.semaphore.co/api/v4/messages';

    private const MAX_LENGTH = 155;

    public function send(string $to, string $message): void
    {
        $number = PhoneNumber::toSemaphore($to);

        if ($number === null) {
            // Not retryable — a malformed number will not fix itself.
            Log::warning('Semaphore: refusing to send to an unparseable number.', [
                'to' => PhoneNumber::mask($to),
            ]);

            return;
        }

        if (! SmsAllowlist::permits($to)) {
            Log::info('Semaphore: recipient not on SMS_ALLOWLIST; message suppressed.', [
                'to' => PhoneNumber::mask($to),
            ]);

            return;
        }

        $body = $this->truncate($message);

        try {
            // No ->retry() here: this runs inside a single-threaded `artisan
            // serve` during the cron queue drain, so an in-process retry stalls
            // the whole site. The queue's $tries spreads retries across ticks.
            $payload = [
                'apikey' => config('services.sms.api_key'),
                'number' => $number,
                'message' => $body,
            ];

            // Only sent when a sender name is actually registered on the
            // account. Supplying an unregistered one — 'SEMAPHORE' included —
            // is rejected outright, so an absent config must mean "omit the
            // parameter" rather than "fall back to a plausible-looking name".
            if (filled($senderName = config('services.sms.sender_id'))) {
                $payload['sendername'] = $senderName;
            }

            $response = Http::asForm()
                ->timeout((int) config('services.sms.timeout', 10))
                ->connectTimeout(5)
                ->post(self::ENDPOINT, $payload);
        } catch (ConnectionException $e) {
            throw new SmsDeliveryException('Semaphore: connection failed: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            // Semaphore throttles per source IP and stays tripped for minutes,
            // which on a shared cloud IP is a live failure mode rather than an
            // edge case — name it, so it is not mistaken for a bad key.
            if ($response->status() === 429) {
                throw new SmsDeliveryException(
                    'Semaphore: rate-limited this server (HTTP 429). Wait a few minutes before retrying.'
                );
            }

            // The body is the only thing that distinguishes a gateway fault
            // from a rejected request; without it a 500 says nothing at all.
            throw new SmsDeliveryException(sprintf(
                'Semaphore: HTTP %d from the gateway: %s',
                $response->status(),
                self::summarize($response->body()),
            ));
        }

        $payload = $response->json();

        // Success is a JSON *list* of message objects. Anything else — e.g.
        // {"number":["The number field is invalid."]} or
        // {"apikey":["Invalid apikey."]} — is an error envelope.
        if (! is_array($payload)) {
            throw new SmsDeliveryException('Semaphore: unreadable response body.');
        }

        if (! array_is_list($payload)) {
            throw new SmsDeliveryException('Semaphore: '.$this->flattenErrors($payload));
        }

        if ($payload === []) {
            throw new SmsDeliveryException('Semaphore: gateway accepted the request but queued no messages.');
        }

        foreach ($payload as $entry) {
            if (! is_array($entry) || ! isset($entry['message_id'])) {
                throw new SmsDeliveryException('Semaphore: response entry is missing a message_id.');
            }

            $status = (string) ($entry['status'] ?? '');

            if (in_array($status, ['Failed', 'Refunded'], true)) {
                Log::warning('Semaphore: gateway reported a failed message.', [
                    'to' => PhoneNumber::mask($to),
                    'message_id' => $entry['message_id'],
                    'status' => $status,
                ]);

                throw new SmsDeliveryException("Semaphore: message status '{$status}'.");
            }
        }

        Log::info('Semaphore: message queued.', [
            'to' => PhoneNumber::mask($to),
            'message_id' => $payload[0]['message_id'],
            'length' => strlen($body),
        ]);
    }

    /**
     * Collapse a response body to one short readable line. Gateways answer with
     * anything from JSON to a WAF's HTML error page, and neither belongs in a
     * flash message at full length. Only the request carries the API key, so
     * there is nothing here to redact.
     */
    public static function summarize(string $body): string
    {
        $collapsed = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));

        return $collapsed === '' ? '(empty response body)' : Str::limit($collapsed, 200);
    }

    private function truncate(string $message): string
    {
        if (strlen($message) <= self::MAX_LENGTH) {
            return $message;
        }

        Log::warning('Semaphore: message exceeded the single-segment budget and was truncated.', [
            'length' => strlen($message),
            'limit' => self::MAX_LENGTH,
        ]);

        return Str::limit($message, self::MAX_LENGTH);
    }

    /**
     * Flatten Laravel-style {"field": ["msg", ...]} error envelopes to one line.
     *
     * @param  array<string, mixed>  $payload
     */
    private function flattenErrors(array $payload): string
    {
        $messages = [];

        foreach ($payload as $field => $errors) {
            foreach ((array) $errors as $error) {
                $messages[] = is_scalar($error) ? "{$field}: {$error}" : "{$field}: unreadable error";
            }
        }

        return $messages === [] ? 'gateway returned an unrecognised error.' : implode('; ', $messages);
    }
}

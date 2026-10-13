<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\SendTestNotificationRequest;
use App\Services\Sms\LogSmsProvider;
use App\Services\Sms\NullSmsProvider;
use App\Services\Sms\SemaphoreSmsProvider;
use App\Services\Sms\SmsProvider;
use App\Support\NotificationSamples;
use App\Support\PhoneNumber;
use App\Support\SmsAllowlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff utility: sends a sample notification to an address or number a staff
 * member types in, so email (Resend) and SMS (Semaphore) delivery can be proved
 * from the browser instead of a production shell.
 *
 * Authenticated staff only, which is looser than it should be — the page
 * reveals delivery configuration and every SMS send is billed. It is intended
 * to sit behind a super-admin role once the app grows one; until then the
 * route is deliberately not linked from anywhere a patient can reach.
 *
 * It sends with Notification::sendNow, deliberately bypassing the queue — a
 * provider rejection has to surface on the page, not in failed_jobs. Nothing is
 * written to the database.
 */
class NotificationTestController extends Controller
{
    private const BALANCE_CACHE_KEY = 'sms:semaphore-balance';

    public function index(): Response
    {
        return Inertia::render('ClinicStaff/NotificationTest', [
            'samples' => NotificationSamples::labels(),
            'result' => session('testNotificationResult'),
            'delivery' => $this->deliveryConfig(),
        ]);
    }

    public function send(SendTestNotificationRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $sample = $validated['sample'];
        $channels = array_values(array_unique($validated['channels']));
        $phone = $validated['phone'] ?? null;

        ['patient' => $patient, 'notifications' => $samples] = NotificationSamples::build(
            $validated['email'] ?? null,
            $phone,
        );

        // One sendNow per channel. Sending them together means the first
        // failure aborts the rest and there is no way to tell which channel
        // actually delivered — the SMS throwing reported the already-sent
        // email as failed too.
        $results = [];

        foreach ($channels as $channel) {
            try {
                Notification::sendNow($patient, $samples[$sample], [$channel]);

                $results[] = [
                    'channel' => $channel,
                    'ok' => true,
                    'message' => $this->suppressionWarning($channel, $phone),
                ];
            } catch (\Throwable $e) {
                Log::warning('Notification test send failed.', [
                    'sample' => $sample,
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);

                $results[] = [
                    'channel' => $channel,
                    'ok' => false,
                    'message' => 'Send failed — check the server logs for details.',
                ];
            }
        }

        return redirect()->route('clinical.notifications.test')->with('testNotificationResult', [
            'sample' => NotificationSamples::labels()[$sample],
            'results' => $results,
            'sentAt' => now()->timezone('Asia/Manila')->toDayDateTimeString(),
        ]);
    }

    /**
     * A channel can accept a message and still deliver nothing: the log and
     * null drivers swallow it, and Semaphore drops anything off SMS_ALLOWLIST
     * with an info log and a normal return. Each of those reaches here as a
     * success, so the caveat has to be stated or the page reports a green send
     * for a text that never left the building.
     */
    private function suppressionWarning(string $channel, ?string $phone): ?string
    {
        if ($channel === 'mail') {
            return in_array(config('mail.default'), ['log', 'array'], true)
                ? 'Written to the log by the "'.config('mail.default').'" mailer — no email was actually sent.'
                : null;
        }

        $driver = $this->smsDriver();

        if ($driver !== 'semaphore') {
            return 'Handled by the "'.$driver.'" driver — no text was actually sent.';
        }

        if (! SmsAllowlist::permits($phone)) {
            return PhoneNumber::mask($phone).' is not on SMS_ALLOWLIST, so Semaphore suppressed it.';
        }

        return null;
    }

    /**
     * What the app will actually do with a send, so a failure reads as either
     * "config is wrong" or "the provider rejected it". Credentials themselves
     * are never exposed — only whether one is present.
     *
     * @return array<string, mixed>
     */
    private function deliveryConfig(): array
    {
        $driver = $this->smsDriver();

        // Masked: this page is opened on a shared clinic screen.
        $allowlist = array_map(PhoneNumber::mask(...), SmsAllowlist::entries());

        return [
            'mail' => [
                'mailer' => (string) config('mail.default'),
                'from' => (string) config('mail.from.address'),
                'reply_to' => config('mail.reply_to.address'),
                'resend_key_set' => filled(config('services.resend.key')),
            ],
            'sms' => [
                'driver' => $driver,
                'configured' => config('services.sms.provider') ?? '(unset)',
                // Blank is the correct state for an account with no registered
                // sender name, so it is labelled rather than left looking unset.
                'sender_id' => filled(config('services.sms.sender_id'))
                    ? (string) config('services.sms.sender_id')
                    : '(Semaphore default)',
                'timeout' => (int) config('services.sms.timeout'),
                'api_key_set' => filled(config('services.sms.api_key')),
                'allowlist' => $allowlist,
                'balance' => $driver === 'semaphore' ? $this->semaphoreBalance() : null,
            ],
        ];
    }

    /**
     * What AppServiceProvider actually bound, not what the env asked for.
     * env('SMS_PROVIDER=null') arrives here as PHP null and silently degrades
     * to the log driver — reporting the configured string alone would tell
     * staff texts are off when they are merely going to a file.
     */
    private function smsDriver(): string
    {
        $provider = app(SmsProvider::class);

        return match (true) {
            $provider instanceof SemaphoreSmsProvider => 'semaphore',
            $provider instanceof NullSmsProvider => 'null',
            $provider instanceof LogSmsProvider => 'log',
            default => 'unknown',
        };
    }

    /**
     * Semaphore rate-limits per source IP and stays tripped for minutes, and
     * that budget is shared with real patient SMS. Fetching the balance on
     * every page load once throttled the whole deploy — so it is cached, and
     * failures are cached too, since retrying a throttled endpoint on each
     * render is exactly what caused the problem.
     *
     * @return array{balance: float|null, error: string|null, checkedAt: string}
     */
    private function semaphoreBalance(): array
    {
        $fetch = function (): array {
            try {
                $response = Http::timeout((int) config('services.sms.timeout', 10))
                    ->connectTimeout(5)
                    ->get('https://api.semaphore.co/api/v4/account', [
                        'apikey' => config('services.sms.api_key'),
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Notification test page: Semaphore request threw.', ['error' => $e->getMessage()]);

                return $this->balanceError('could not reach Semaphore — connection error.');
            }

            if ($response->status() === 429) {
                return $this->balanceError('rate-limited by Semaphore (HTTP 429) — wait a few minutes.');
            }

            if ($response->failed()) {
                return $this->balanceError(sprintf(
                    'HTTP %d — %s',
                    $response->status(),
                    SemaphoreSmsProvider::summarize($response->body()),
                ));
            }

            $balance = $response->json('credit_balance');

            if (! is_numeric($balance)) {
                return $this->balanceError('unreadable response: '.SemaphoreSmsProvider::summarize($response->body()));
            }

            return [
                'balance' => (float) $balance,
                'error' => null,
                'checkedAt' => now()->toIso8601String(),
            ];
        };

        $cached = Cache::get(self::BALANCE_CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $result = $fetch();

        // A failure is held briefly rather than for the full window, so a
        // cleared throttle is picked up without another storm of requests.
        Cache::put(
            self::BALANCE_CACHE_KEY,
            $result,
            $result['error'] === null ? now()->addMinutes(15) : now()->addMinutes(2),
        );

        return $result;
    }

    /**
     * @return array{balance: null, error: string, checkedAt: string}
     */
    private function balanceError(string $reason): array
    {
        Log::warning('Notification test page: Semaphore balance lookup failed.', ['reason' => $reason]);

        return ['balance' => null, 'error' => $reason, 'checkedAt' => now()->toIso8601String()];
    }
}

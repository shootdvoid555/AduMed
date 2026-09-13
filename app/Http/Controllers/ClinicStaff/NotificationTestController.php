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
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TEMPORARY demo tool: sends a sample notification to an address or number a
 * staff member types in, so email (Resend) and SMS (Semaphore) delivery can be
 * proved from the browser instead of a production shell.
 *
 * It sends with Notification::sendNow, deliberately bypassing the queue — a
 * provider rejection has to surface on the page, not in failed_jobs. Nothing is
 * written to the database.
 */
class NotificationTestController extends Controller
{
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

        ['patient' => $patient, 'notifications' => $samples] = NotificationSamples::build(
            $validated['email'] ?? null,
            $validated['phone'] ?? null,
        );

        try {
            Notification::sendNow($patient, $samples[$sample], $channels);
        } catch (\Throwable $e) {
            Log::warning('Notification test send failed.', [
                'sample' => $sample,
                'channels' => $channels,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('clinical.notifications.test')->with('testNotificationResult', [
                'ok' => false,
                'sample' => NotificationSamples::labels()[$sample],
                'channels' => $channels,
                'message' => $e->getMessage(),
            ]);
        }

        return redirect()->route('clinical.notifications.test')->with('testNotificationResult', [
            'ok' => true,
            'sample' => NotificationSamples::labels()[$sample],
            'channels' => $channels,
            'sentAt' => now()->timezone('Asia/Manila')->toDayDateTimeString(),
        ]);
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
        // What AppServiceProvider actually bound, not what the env asked for.
        // env('SMS_PROVIDER=null') arrives here as PHP null and silently
        // degrades to the log driver — reporting the configured string alone
        // would tell staff texts are off when they are merely going to a file.
        $driver = match (true) {
            app(SmsProvider::class) instanceof SemaphoreSmsProvider => 'semaphore',
            app(SmsProvider::class) instanceof NullSmsProvider => 'null',
            app(SmsProvider::class) instanceof LogSmsProvider => 'log',
            default => 'unknown',
        };

        $allowlist = collect(explode(',', (string) config('services.sms.allowlist')))
            ->map(fn (string $n): string => trim($n))
            ->filter()
            // Masked: this page is opened on a shared clinic screen.
            ->map(fn (string $n): string => PhoneNumber::mask($n))
            ->values()
            ->all();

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
                'sender_id' => (string) config('services.sms.sender_id'),
                'timeout' => (int) config('services.sms.timeout'),
                'allowlist' => $allowlist,
                'balance' => $driver === 'semaphore' ? $this->semaphoreBalance() : null,
            ],
        ];
    }

    /**
     * Semaphore is prepaid and signals errors with HTTP 200, so the balance is
     * read the same guarded way CheckSmsBalanceCommand reads it. Null on any
     * failure — the page must still render when Semaphore is unreachable.
     */
    private function semaphoreBalance(): ?float
    {
        try {
            $response = Http::timeout((int) config('services.sms.timeout', 10))
                ->connectTimeout(5)
                ->get('https://api.semaphore.co/api/v4/account', [
                    'apikey' => config('services.sms.api_key'),
                ]);
        } catch (\Throwable $e) {
            Log::warning('Notification test page: could not reach Semaphore.', ['error' => $e->getMessage()]);

            return null;
        }

        $balance = $response->json('credit_balance');

        return $response->successful() && is_numeric($balance) ? (float) $balance : null;
    }
}

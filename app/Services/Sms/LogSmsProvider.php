<?php

namespace App\Services\Sms;

use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

/**
 * Logs instead of sending. The default driver, and what every environment runs
 * until SMS_PROVIDER is flipped to `semaphore` — it makes message copy and
 * delivery timing reviewable without spending credits or texting a patient.
 *
 * The recipient is masked because these lines end up in Render's stderr, which
 * is readable by anyone with dashboard access.
 */
class LogSmsProvider implements SmsProvider
{
    public function send(string $to, string $message): void
    {
        Log::info('SMS (log driver — not actually sent)', [
            'to' => PhoneNumber::mask($to),
            'message' => $message,
            'length' => strlen($message),
        ]);
    }
}

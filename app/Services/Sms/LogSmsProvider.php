<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Placeholder SMS provider — logs instead of sending.
 * Swap the App\Services\Sms\SmsProvider binding in AppServiceProvider
 * for a real provider (e.g. Semaphore, Twilio) once one is chosen.
 */
class LogSmsProvider implements SmsProvider
{
    public function send(string $to, string $message): void
    {
        Log::info('SMS (placeholder — not actually sent)', [
            'to' => $to,
            'message' => $message,
        ]);
    }
}

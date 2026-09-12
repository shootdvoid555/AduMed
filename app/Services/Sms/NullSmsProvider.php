<?php

namespace App\Services\Sms;

/**
 * Discards every message. Used by the test suite (pinned via phpunit.xml) and
 * available as SMS_PROVIDER=null — an env-only kill switch that stops all
 * outbound SMS without a code change or redeploy.
 */
class NullSmsProvider implements SmsProvider
{
    public function send(string $to, string $message): void
    {
        //
    }
}

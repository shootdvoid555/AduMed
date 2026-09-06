<?php

namespace App\Services\Sms;

interface SmsProvider
{
    /**
     * Send an SMS message to the given phone number.
     */
    public function send(string $to, string $message): void;
}

<?php

namespace App\Notifications\Channels;

use App\Services\Sms\SmsProvider;
use App\Support\PhoneNumber;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class SmsChannel
{
    public function __construct(
        protected SmsProvider $provider
    ) {}

    /**
     * Send the given notification via SMS.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        $phone = $notifiable->routeNotificationFor('sms', $notification)
            ?? $notifiable->phone
            ?? null;

        if (! $phone) {
            return;
        }

        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            // Return rather than throw: bad data will not fix itself on retry,
            // and failing here would also abort the remaining channels.
            Log::warning('SmsChannel: skipping notification, recipient number is not a PH mobile number.', [
                'notifiable' => $notifiable::class,
                'notification' => $notification::class,
            ]);

            return;
        }

        $this->provider->send($normalized, $notification->toSms($notifiable));
    }
}

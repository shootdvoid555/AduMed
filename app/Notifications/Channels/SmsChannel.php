<?php

namespace App\Notifications\Channels;

use App\Services\Sms\SmsProvider;
use Illuminate\Notifications\Notification;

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

        $message = $notification->toSms($notifiable);

        $this->provider->send($phone, $message);
    }
}

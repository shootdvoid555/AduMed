<?php

namespace App\Models\Concerns;

use App\Support\PhoneNumber;
use Illuminate\Notifications\Notification;

/**
 * Single seam for "where does an SMS to this model go, and should it go at
 * all". Opt-out lives here so that adding an `sms_opt_out` column later
 * silences every notification type at once rather than one by one.
 */
trait RoutesSmsNotifications
{
    public function routeNotificationForSms(?Notification $notification = null): ?string
    {
        if ($this->getAttribute('sms_opt_out')) {
            return null;
        }

        return PhoneNumber::normalize($this->getAttribute('phone'));
    }
}

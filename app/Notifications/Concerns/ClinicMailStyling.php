<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait ClinicMailStyling
{
    /**
     * Point replies at a monitored clinic inbox. Mail goes out from a no-reply
     * sending domain, so without this a patient's reply vanishes.
     */
    protected function withClinicReplyTo(MailMessage $message): MailMessage
    {
        $address = config('mail.reply_to.address');

        if (filled($address)) {
            $message->replyTo($address, config('mail.reply_to.name'));
        }

        return $message;
    }
}

<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait ClinicMailStyling
{
    /**
     * Whether this notifiable should receive the mail channel at all: they
     * need an address, and they must not have opted out on their account page.
     *
     * Deliberately not applied to transactional mail a patient cannot opt out
     * of without locking themselves out — account activation, most notably.
     */
    protected function wantsMail(object $notifiable): bool
    {
        return filled($notifiable->email)
            && ! $notifiable->getAttribute('email_opt_out');
    }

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

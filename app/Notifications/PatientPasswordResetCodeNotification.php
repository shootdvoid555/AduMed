<?php

namespace App\Notifications;

use App\Notifications\Concerns\ClinicMailStyling;
use App\Notifications\Concerns\EscapesMarkdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientPasswordResetCodeNotification extends Notification
{
    use ClinicMailStyling;
    use EscapesMarkdown;

    public function __construct(
        public readonly string $code
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Reset your Adamson University clinic account password')
            ->greeting($this->markdownLine('Hello Klasmeyt %s,', $notifiable->first_name ?? $notifiable->name ?? 'there'))
            ->line('We received a request to reset your patient portal password. Use the code below to complete the reset.')
            ->line('**'.$this->code.'**')
            ->line('This code expires in 15 minutes. If you did not request this, you can safely ignore this message.')
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }
}

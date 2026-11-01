<?php

namespace App\Notifications;

use App\Notifications\Concerns\ClinicMailStyling;
use App\Notifications\Concerns\EscapesMarkdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a patient that clinic staff changed their portal account: set a new
 * password, or changed the email on file. Carries no password, no address
 * and no other account detail, only the fact of the change and who to call.
 *
 * Not gated on email_opt_out, for the same reason as the activation email:
 * a patient must be able to learn that their account was changed.
 */
class PatientAccountSecurityNotification extends Notification
{
    use ClinicMailStyling;
    use EscapesMarkdown;

    public const PASSWORD_RESET = 'password-reset';

    public const EMAIL_CHANGED = 'email-changed';

    /**
     * @param  self::PASSWORD_RESET|self::EMAIL_CHANGED  $change
     */
    public function __construct(
        public readonly string $change,
        public readonly ?string $firstName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->greeting($this->markdownLine('Hello Klasmeyt %s,', $this->firstName ?: 'there'));

        if ($this->change === self::EMAIL_CHANGED) {
            $message->subject('The email on your Adamson University clinic account was changed')
                ->line('Clinic staff changed the email address on your patient portal account. Password reset codes and clinic messages will now go to the new address.');
        } else {
            $message->subject('Your Adamson University clinic account password was reset')
                ->line('Clinic staff set a new password for your patient portal account. You will be asked to choose your own password the next time you sign in.');
        }

        $message->line('If you did not ask the clinic for this, please contact the clinic as soon as possible.')
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }
}

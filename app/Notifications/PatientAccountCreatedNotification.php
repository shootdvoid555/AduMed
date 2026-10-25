<?php

namespace App\Notifications;

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\Concerns\ClinicMailStyling;
use App\Support\PhoneNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Welcome message for a patient the clinic has just registered.
 *
 * The account has no password anyone knows until the patient sets one: the
 * email carries a signed, expiring, single-use activation link for that. Also
 * re-sent by staff from Patient Management to a still-pending patient.
 */
class PatientAccountCreatedNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    private const LINK_LIFETIME_DAYS = 7;

    /**
     * Channels this instance is limited to, or null for all that apply. Lets
     * the mail go out immediately (notifyNow) while the SMS stays queued —
     * see App\Support\ActivationInvite. via()'s own checks still decide.
     *
     * @var list<string>|null
     */
    public ?array $onlyChannels = null;

    public function __construct(
        public Student|Employee $patient
    ) {}

    /**
     * @param  list<string>  $channels
     */
    public function onlyChannels(array $channels): static
    {
        $this->onlyChannels = $channels;

        return $this;
    }

    /**
     * No database channel: this is sent before the patient has ever opened
     * the portal, so an in-app copy would sit unread behind the very sign-in
     * it is meant to help them reach.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = [];

        // Not gated on email_opt_out: this mail carries the activation link.
        // A patient who opted out of clinic email would otherwise have no way
        // to ever reach their account and undo that choice.
        if (filled($notifiable->email)) {
            $channels[] = 'mail';
        }

        if (PhoneNumber::isValid($notifiable->phone)) {
            $channels[] = 'sms';
        }

        return $this->onlyChannels === null
            ? $channels
            : array_values(array_intersect($channels, $this->onlyChannels));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Activate your Adamson University clinic account')
            ->greeting('Hello '.($notifiable->first_name ?? $notifiable->name ?? 'there').',')
            ->line('The Adamson University clinic has created a patient portal account for you. Use the link below to set your own password and finish activating it.')
            ->action('Activate my account', $this->activationUrl($notifiable))
            ->line('This link expires in '.self::LINK_LIFETIME_DAYS.' days and works only once. If it has expired, contact the clinic for help getting into your account.')
            ->line('If you were not expecting this message, please let the clinic know.')
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }

    /**
     * The SMS deliberately carries no link: a signed URL runs about 150
     * characters on its own and would blow the single-segment budget. With no
     * email on file there is nowhere to send one yet, so say so rather than
     * pointing the patient at an inbox they don't have.
     */
    public function toSms(object $notifiable): string
    {
        return filled($notifiable->email)
            ? 'AduMed: The Adamson University clinic created a patient portal account for you. Check your email to activate it.'
            : 'AduMed: The Adamson University clinic created a patient portal account for you. To activate it, ask the clinic to add your email address.';
    }

    private function activationUrl(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'patient.activate',
            now()->addDays(self::LINK_LIFETIME_DAYS),
            [
                'type' => $notifiable instanceof Student ? 'student' : 'employee',
                'id' => $notifiable->getKey(),
            ],
        );
    }
}

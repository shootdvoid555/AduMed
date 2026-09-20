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
 * The staff-side registration derives an initial password from the patient's
 * own details, which makes it guessable from a student ID alone. It is
 * therefore never transmitted — not by email, not by SMS. The email carries a
 * signed, expiring activation link instead; staff can still read the initial
 * password to a walk-in face to face, which is a channel an attacker with a
 * student directory cannot reach.
 */
class PatientAccountCreatedNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    private const LINK_LIFETIME_DAYS = 7;

    public function __construct(
        public Student|Employee $patient
    ) {}

    /**
     * No database channel: the patient cannot sign in yet, so there is nowhere
     * for an in-app notification to be read.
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

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Activate your Adamson University clinic account')
            ->greeting('Hello '.($notifiable->first_name ?? $notifiable->name ?? 'there').',')
            ->line('The Adamson University clinic has created a patient portal account for you. Use the link below to set your own password and finish activating it.')
            ->action('Activate my account', $this->activationUrl($notifiable))
            ->line('This link expires in '.self::LINK_LIFETIME_DAYS.' days. If it has already expired, visit the clinic and staff can issue a new one.')
            ->line('If you were not expecting this, you can ignore this message — the account cannot be used until it is activated.')
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }

    /**
     * The SMS deliberately carries no link: a signed URL runs about 150
     * characters on its own and would blow the single-segment budget.
     */
    public function toSms(object $notifiable): string
    {
        return 'AduMed: The Adamson University clinic created a patient portal account for you. Check your email to activate it.';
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

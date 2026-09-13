<?php

namespace App\Notifications;

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Notifications\Concerns\ClinicMailStyling;
use App\Support\PhoneNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Sent when a reschedule offer lapses unanswered and the request is closed.
 *
 * Separate from AppointmentStatusChangedNotification because nothing a staff
 * member did triggers it — the patient needs to be told why a request they
 * were still thinking about has disappeared.
 */
class RescheduleOfferExpiredNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public StudentAppointment $appointment,
        public ?Carbon $proposed = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($this->wantsMail($notifiable)) {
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
            ->subject('Your reschedule offer has expired')
            ->greeting('Hello '.($notifiable->first_name ?? $notifiable->name ?? 'there').',');

        if ($this->proposed !== null) {
            $message->line('The slot the clinic offered you — '.$this->proposed->format('l, F j, Y').' at '.$this->proposed->format('g:i A').' — was not accepted in time, so it has been released for other patients.');
        } else {
            $message->line('A reschedule offer on your appointment expired before it was accepted.');
        }

        $message
            ->line('Your request is now closed. You are welcome to book a new appointment whenever it suits you.')
            ->action('Book an appointment', url($this->bookingUrl($notifiable)))
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }

    /**
     * Plain ASCII, single 160-character GSM-7 segment.
     */
    public function toSms(object $notifiable): string
    {
        return $this->proposed !== null
            ? sprintf(
                'AduMed: The slot offered to you (%s %s) expired and was released. Please book a new appointment in the portal.',
                $this->proposed->format('M j'),
                $this->proposed->format('g:i A'),
            )
            : 'AduMed: A reschedule offer on your appointment expired. Please book a new appointment in the portal.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Your reschedule offer has expired',
            'message' => $this->proposed !== null
                ? sprintf(
                    'The slot offered to you on %s at %s expired and was released. Your request is closed — book again whenever you are ready.',
                    $this->proposed->format('F j, Y'),
                    $this->proposed->format('g:i A'),
                )
                : 'A reschedule offer on your appointment expired. Your request is closed — book again whenever you are ready.',
            'appointment_id' => $this->appointment->id,
            'status' => 'cancelled',
            'scheduled_at' => $this->proposed?->toIso8601String(),
            'clinic_branch' => $this->appointment->clinic_branch,
            'appointment_type' => $this->appointment->appointment_type,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function bookingUrl(object $notifiable): string
    {
        return $notifiable instanceof Student ? '/student/appointments' : '/employee/appointments';
    }
}

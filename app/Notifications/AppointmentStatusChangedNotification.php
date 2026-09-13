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
 * Sent when clinic staff approve, reject or reschedule an appointment — the
 * three events a patient previously only learned about by logging in and
 * noticing a changed row.
 *
 * One class rather than three: the copy differs by about two sentences, and a
 * single class keeps the channel list, retry policy and SMS budget in one place.
 */
class AppointmentStatusChangedNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public StudentAppointment $appointment,
        public string $status,
        public ?string $remark = null,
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
        $when = $this->when();

        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Hello '.($notifiable->first_name ?? $notifiable->name ?? 'there').',');

        $message = match ($this->status) {
            'approved' => $message
                ->line('Good news — the clinic has approved your appointment request.')
                ->line('**Date:** '.$when->format('l, F j, Y'))
                ->line('**Time:** '.$when->format('g:i A'))
                ->line('**Branch:** '.($this->appointment->clinic_branch ?? 'To be confirmed'))
                ->line('**Type:** '.($this->appointment->appointment_type ?? 'General'))
                ->line('Please bring your school ID and arrive about ten minutes early.'),
            'rejected' => $message
                ->error()
                ->line('The clinic was not able to accommodate your appointment request for '.$when->format('l, F j, Y').' at '.$when->format('g:i A').'.')
                ->line('You are welcome to book another slot through the portal.'),
            'rescheduled' => $this->offerLines($message, $when),
            default => $message
                ->line('The status of your appointment on '.$when->format('l, F j, Y').' is now "'.$this->status.'".'),
        };

        if (filled($this->remark)) {
            $message->line('**Note from the clinic:** '.$this->remark);
        }

        $message
            ->action('View my appointments', url($this->appointmentsUrl($notifiable)))
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }

    /**
     * Plain ASCII, single 160-character GSM-7 segment.
     */
    public function toSms(object $notifiable): string
    {
        $when = $this->when();

        return match ($this->status) {
            'approved' => sprintf(
                'AduMed: Your clinic appointment on %s at %s (%s) is approved. Bring your school ID.',
                $when->format('M j'),
                $when->format('g:i A'),
                $this->appointment->clinic_branch ?? 'the clinic',
            ),
            'rejected' => sprintf(
                'AduMed: Your appointment request for %s at %s was not approved. Please book another slot in the portal.',
                $when->format('M j'),
                $when->format('g:i A'),
            ),
            'rescheduled' => $this->proposed() !== null
                ? sprintf(
                    'AduMed: Your %s appointment must move. New slot offered: %s %s. Accept or decline in the portal.',
                    $when->format('M j'),
                    $this->proposed()->format('M j'),
                    $this->proposed()->format('g:i A'),
                )
                : sprintf(
                    'AduMed: Your appointment on %s at %s must be moved. Please book a new slot in the portal.',
                    $when->format('M j'),
                    $when->format('g:i A'),
                ),
            default => sprintf(
                'AduMed: Your appointment on %s is now %s. See the portal for details.',
                $when->format('M j'),
                $this->status,
            ),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $when = $this->when();

        return [
            'title' => $this->subject(),
            'message' => $this->databaseMessage($when),
            'appointment_id' => $this->appointment->id,
            'status' => $this->status,
            'remark' => $this->remark,
            'scheduled_at' => $when->toIso8601String(),
            'proposed_scheduled_at' => $this->proposed()?->toIso8601String(),
            'offer_expires_at' => $this->appointment->reschedule_offer_expires_at?->toIso8601String(),
            'clinic_branch' => $this->appointment->clinic_branch,
            'appointment_type' => $this->appointment->appointment_type,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function databaseMessage(Carbon $when): string
    {
        $base = match ($this->status) {
            'approved' => sprintf('Your appointment on %s at %s has been approved.', $when->format('F j, Y'), $when->format('g:i A')),
            'rejected' => sprintf('Your appointment request for %s at %s was not approved.', $when->format('F j, Y'), $when->format('g:i A')),
            'rescheduled' => $this->proposed() !== null
                ? sprintf(
                    'Your appointment on %s at %s must be moved. The clinic is offering %s at %s — accept or decline it on your home page.',
                    $when->format('F j, Y'),
                    $when->format('g:i A'),
                    $this->proposed()->format('F j, Y'),
                    $this->proposed()->format('g:i A'),
                )
                : sprintf('Your appointment on %s at %s needs to be rescheduled. Please book a new slot.', $when->format('F j, Y'), $when->format('g:i A')),
            default => sprintf('Your appointment on %s is now "%s".', $when->format('F j, Y'), $this->status),
        };

        return filled($this->remark) ? $base.' '.$this->remark : $base;
    }

    private function subject(): string
    {
        return match ($this->status) {
            'approved' => 'Your clinic appointment is approved',
            'rejected' => 'Your clinic appointment request was not approved',
            'rescheduled' => 'Your clinic appointment needs to be rescheduled',
            default => 'Update on your clinic appointment',
        };
    }

    private function when(): Carbon
    {
        return $this->appointment->scheduled_at ?? $this->appointment->appointment_date ?? now();
    }

    private function proposed(): ?Carbon
    {
        return $this->appointment->proposed_scheduled_at;
    }

    /**
     * The reschedule body.
     *
     * Two shapes, because rows rescheduled before offers existed have no
     * proposed slot to name — those keep the old "go and book another" copy
     * rather than rendering a blank date.
     */
    private function offerLines(MailMessage $message, Carbon $when): MailMessage
    {
        $proposed = $this->proposed();

        if ($proposed === null) {
            return $message
                ->line('The clinic needs to move your appointment, originally set for '.$when->format('l, F j, Y').' at '.$when->format('g:i A').'.')
                ->line('Please book a new slot through the portal at a time that suits you.');
        }

        $message
            ->line('The clinic needs to move your appointment, originally set for '.$when->format('l, F j, Y').' at '.$when->format('g:i A').'.')
            ->line('They have set aside this slot for you instead:')
            ->line('**Date:** '.$proposed->format('l, F j, Y'))
            ->line('**Time:** '.$proposed->format('g:i A'))
            ->line('**Branch:** '.($this->appointment->clinic_branch ?? 'To be confirmed'));

        if ($expires = $this->appointment->reschedule_offer_expires_at) {
            $message->line('Please accept or decline by '.$expires->format('l, F j, Y').'. The slot is held for you until then.');
        }

        return $message->line('If you decline, your request is closed and you are welcome to book a different time.');
    }

    private function appointmentsUrl(object $notifiable): string
    {
        // Offers are answered on the home page, so that is where the mail and
        // SMS should land when there is one outstanding.
        if ($this->status === 'rescheduled' && $this->proposed() !== null) {
            return $notifiable instanceof Student ? '/student/home' : '/employee/home';
        }

        return $notifiable instanceof Student ? '/student/appointments' : '/employee/appointments';
    }
}

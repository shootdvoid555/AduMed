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

class AppointmentReminderNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    /**
     * Queued notifications are dispatched as their own jobs, independently of
     * the job that sent them, so retry policy has to live here too.
     */
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public StudentAppointment $appointment
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * Mail before sms on purpose: a channel exception aborts the remaining
     * channels for that notifiable, so the higher-value email must be sent
     * before the channel most likely to fail.
     *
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

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->when();

        $message = (new MailMessage)
            ->subject('Reminder: your clinic appointment on '.$when->format('F j'))
            ->greeting('Hello '.($notifiable->first_name ?? $notifiable->name ?? 'there').',')
            ->line('This is a reminder of your upcoming appointment at the Adamson University clinic.')
            ->line('**Date:** '.$when->format('l, F j, Y'))
            ->line('**Time:** '.$when->format('g:i A'))
            ->line('**Branch:** '.($this->appointment->clinic_branch ?? 'To be confirmed'))
            ->line('**Type:** '.($this->appointment->appointment_type ?? 'General'));

        if (filled($this->appointment->reason)) {
            $message->line('**Reason:** '.$this->appointment->reason);
        }

        $message
            ->line('Please bring your school ID and arrive about ten minutes early. If you can no longer make it, cancel through the portal so the slot can go to another patient.')
            ->action('View my appointments', url($this->appointmentsUrl($notifiable)))
            ->salutation('Adamson University Clinic');

        return $this->withClinicReplyTo($message);
    }

    /**
     * Get the SMS representation of the notification.
     *
     * Plain ASCII and well under 160 characters: Semaphore bills per 160 GSM-7
     * characters, and one non-GSM character drops the segment size to 70.
     */
    public function toSms(object $notifiable): string
    {
        $when = $this->when();

        return sprintf(
            'AduMed: Reminder of your clinic appointment on %s at %s, %s. Reply is not monitored; cancel via the portal.',
            $when->format('M j'),
            $when->format('g:i A'),
            $this->appointment->clinic_branch ?? 'the clinic',
        );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $when = $this->when();

        return [
            'title' => 'Appointment reminder',
            'message' => sprintf(
                'You have a clinic appointment on %s at %s (%s).',
                $when->format('F j, Y'),
                $when->format('g:i A'),
                $this->appointment->clinic_branch ?? 'the clinic',
            ),
            'appointment_id' => $this->appointment->id,
            'scheduled_at' => $when->toIso8601String(),
            'clinic_branch' => $this->appointment->clinic_branch,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * The appointment's moment. scheduled_at is what the patient booked;
     * appointment_date is only ever stamped at triage, on completed visits.
     */
    private function when(): Carbon
    {
        return $this->appointment->scheduled_at ?? $this->appointment->appointment_date ?? now();
    }

    private function appointmentsUrl(object $notifiable): string
    {
        return $notifiable instanceof Student ? '/student/appointments' : '/employee/appointments';
    }
}

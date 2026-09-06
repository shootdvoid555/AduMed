<?php

namespace App\Notifications;

use App\Models\StudentAppointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public StudentAppointment $appointment
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        if (! empty($notifiable->phone)) {
            $channels[] = 'sms';
        }

        return $channels;
    }

    /**
     * Get the mail representation of the notification.
     *
     * TODO: placeholder copy — customize subject/body/branding freely.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->appointment->appointment_date?->format('l, F j, Y')
            ?? $this->appointment->scheduled_at?->format('l, F j, Y g:i A');

        return (new MailMessage)
            ->subject('Appointment Reminder — customize me')
            ->greeting('Hello '.($this->appointment->full_name ?? '').',')
            ->line("This is a reminder that you have a clinic appointment scheduled for {$when}.")
            ->line('Branch: '.($this->appointment->clinic_branch ?? 'N/A'))
            ->line('Reason: '.($this->appointment->reason ?? 'N/A'))
            ->line('— Placeholder message. Edit this to match how you want reminders to read. —');
    }

    /**
     * Get the SMS representation of the notification.
     *
     * TODO: placeholder copy — customize freely.
     */
    public function toSms(object $notifiable): string
    {
        $when = $this->appointment->appointment_date?->format('M j, Y')
            ?? $this->appointment->scheduled_at?->format('M j, Y g:i A');

        return "Reminder: you have a clinic appointment on {$when} at ".($this->appointment->clinic_branch ?? 'the clinic').'. (Placeholder SMS — customize me.)';
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Appointment Reminder',
            'message' => 'You have an appointment scheduled for tomorrow.',
            'appointment_id' => $this->appointment->id,
            'appointment_date' => $this->appointment->appointment_date?->toIso8601String(),
            'clinic_branch' => $this->appointment->clinic_branch,
            'generated_at' => now()->toIso8601String(),
        ];
    }
}

<?php

namespace App\Notifications;

use App\Notifications\Concerns\ClinicMailStyling;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OutbreakAlertNotification extends Notification implements ShouldQueue
{
    use ClinicMailStyling, Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<int, array<string, mixed>>  $outbreakAreas
     */
    public function __construct(
        public array $summary,
        public array $outbreakAreas
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        // No SMS: an attack-rate breakdown does not fit in 160 characters, and
        // this goes to a handful of admins rather than the patient population.
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->error()
            ->subject(sprintf(
                'Outbreak alert: %d area(s) above the 5%% attack-rate threshold',
                $this->summary['active_outbreaks'],
            ))
            ->greeting('Outbreak threshold exceeded')
            ->line(sprintf(
                '%d area(s) have crossed the 5.0%% attack-rate threshold, across %d case(s) in the last 7 days.',
                $this->summary['active_outbreaks'],
                $this->summary['total_cases_7d'],
            ))
            ->line('**Areas newly over threshold:**');

        foreach ($this->outbreakAreas as $area) {
            $message->line(sprintf(
                '- %s%s — %s%% attack rate (%d case(s) in a population of %d)',
                $area['college'],
                filled($area['department'] ?? null) ? ' / '.$area['department'] : '',
                $area['attack_rate'],
                $area['new_cases'],
                $area['population_at_risk'],
            ));
        }

        $message
            ->action('Open the outbreak dashboard', url(route('dashboard', absolute: false)))
            ->line('Alerts for an area are suppressed for 7 days after the first one, so this is a newly crossed threshold rather than a repeat.');

        return $this->withClinicReplyTo($message);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Outbreak threshold exceeded',
            'message' => "Active outbreak detected: {$this->summary['active_outbreaks']} area(s) exceeded the 5.0% attack-rate threshold.",
            'active_outbreaks' => $this->summary['active_outbreaks'],
            'total_cases_7d' => $this->summary['total_cases_7d'],
            'highest_risk_area' => $this->summary['highest_risk_area'],
            'outbreak_areas' => $this->outbreakAreas,
            'generated_at' => now()->toIso8601String(),
        ];
    }
}

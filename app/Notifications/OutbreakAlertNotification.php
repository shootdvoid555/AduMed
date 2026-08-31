<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OutbreakAlertNotification extends Notification
{
    use Queueable;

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
        return ['database'];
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

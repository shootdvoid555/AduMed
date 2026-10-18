<?php

namespace App\Observers;

use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the analytics rows current when a consultation is completed (or stops
 * being completed). Runs inline so the dashboard is up to date without waiting
 * for a queue worker, and never lets an analytics failure break the clinical save.
 */
class StudentAppointmentAnalyticsObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private AnalyticsRefreshService $analytics) {}

    public function saved(StudentAppointment $appointment): void
    {
        $leftCompleted = $appointment->wasChanged('status') && $appointment->getOriginal('status') === 'completed';

        if ($appointment->status !== 'completed' && ! $leftCompleted) {
            return;
        }

        $this->run($appointment, fn () => $this->analytics->refreshAppointment($appointment));
    }

    public function deleted(StudentAppointment $appointment): void
    {
        $this->run($appointment, fn () => $this->analytics->deleteConsultation($appointment->id));
    }

    private function run(StudentAppointment $appointment, callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            Log::warning('analytics: refresh on completion failed', [
                'consultation_id' => $appointment->id,
                'error' => $e::class,
            ]);
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\StudentAppointment;
use App\Notifications\RescheduleOfferExpiredNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Closes reschedule offers the patient never answered.
 *
 * An outstanding offer holds its slot against every other booking, so leaving
 * one open forever would quietly retire that slot from the schedule. Lapsing
 * the offer cancels the request — matching what a decline does — and returns
 * the slot to the pool.
 */
class ExpireRescheduleOffersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    /**
     * Under the --max-time=45 budget of the cron queue drain. Each offer is
     * committed as it is processed, so a partial run resumes next tick.
     */
    public int $timeout = 40;

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // Expires a minute past $timeout: if a worker is killed outright
        // mid-job, a lock with no expiry would refuse every later run.
        return [(new WithoutOverlapping('appointments:expire-reschedule-offers'))->expireAfter(100)];
    }

    public function handle(): void
    {
        StudentAppointment::query()
            ->where('status', 'rescheduled')
            ->whereNotNull('proposed_scheduled_at')
            ->whereNotNull('reschedule_offer_expires_at')
            ->where('reschedule_offer_expires_at', '<=', now())
            ->chunkById(100, function ($appointments): void {
                foreach ($appointments as $appointment) {
                    $proposed = $appointment->proposed_scheduled_at;

                    $appointment->update([
                        'status' => 'cancelled',
                        'proposed_scheduled_at' => null,
                        'reschedule_offer_expires_at' => null,
                    ]);

                    // Told rather than left to discover it: the patient was
                    // asked for an answer and is owed the outcome of not
                    // giving one.
                    $appointment->patient()?->notify(
                        new RescheduleOfferExpiredNotification($appointment, $proposed)
                    );

                    Log::info('Reschedule offer expired', [
                        'appointment_id' => $appointment->id,
                        'proposed_scheduled_at' => $proposed?->toIso8601String(),
                    ]);
                }
            });
    }
}

<?php

namespace App\Jobs;

use App\Models\StudentAppointment;
use App\Notifications\AppointmentStatusChangedNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Notifies the patients whose pending appointments were cancelled when clinic
 * staff closed a slot in bulk.
 *
 * Takes plain appointment IDs rather than models: the bulk closure runs a mass
 * update() that deliberately never loads the rows, and SerializesModels on a
 * collection of hundreds of appointments would undo that.
 */
class NotifySlotClosureCancellationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public int $timeout = 40;

    /**
     * @param  array<int, int>  $appointmentIds
     */
    public function __construct(
        public array $appointmentIds,
        public ?string $remark = null,
    ) {}

    public function handle(): void
    {
        if ($this->appointmentIds === []) {
            return;
        }

        Log::info('NotifySlotClosureCancellationsJob: notifying cancelled patients.', [
            'count' => count($this->appointmentIds),
        ]);

        StudentAppointment::query()
            ->whereIn('id', $this->appointmentIds)
            ->with(['student', 'employee'])
            ->chunkById(100, function ($appointments): void {
                foreach ($appointments as $appointment) {
                    $patient = $appointment->patient();

                    if ($patient === null) {
                        continue;
                    }

                    // SMS + in-app only, no email: Resend's free tier allows 100
                    // messages a day and a single week-long closure can exhaust
                    // it, while Semaphore is prepaid per credit with no daily cap.
                    $patient->notifyNow(
                        new AppointmentStatusChangedNotification($appointment, 'rejected', $this->remark),
                        ['database', 'sms'],
                    );
                }
            });
    }
}

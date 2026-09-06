<?php

namespace App\Jobs;

use App\Models\StudentAppointment;
use App\Notifications\AppointmentReminderNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendAppointmentRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * The maximum number of seconds the job may run before being timed out.
     */
    public int $timeout = 300;

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new WithoutOverlapping('appointments:send-reminders')];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $tomorrow = now()->addDay()->toDateString();

        $appointments = StudentAppointment::query()
            ->whereDate('appointment_date', $tomorrow)
            ->where('status', 'approved')
            ->with('student')
            ->get();

        Log::info('SendAppointmentRemindersJob: sending reminders', [
            'date' => $tomorrow,
            'count' => $appointments->count(),
        ]);

        foreach ($appointments as $appointment) {
            $appointment->student?->notify(new AppointmentReminderNotification($appointment));
        }
    }
}

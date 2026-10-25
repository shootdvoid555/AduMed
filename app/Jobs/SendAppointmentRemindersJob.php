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
     *
     * Deliberately under the --max-time=45 budget of the cron queue drain: the
     * job marks each appointment as it goes, so a partial run simply continues
     * on the next tick rather than losing work.
     */
    public int $timeout = 40;

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // Expires a minute past $timeout: if a worker is killed outright
        // mid-job, a lock with no expiry would refuse every later run.
        return [(new WithoutOverlapping('appointments:send-reminders'))->expireAfter(100)];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $start = now()->addDay()->startOfDay();
        $end = $start->copy()->addDay();

        // Range filter on COALESCE(appointment_date, scheduled_at) rather than
        // whereDate(). Two reasons: patients only ever write scheduled_at (the
        // old whereDate('appointment_date') matched nothing but already-triaged
        // visits), and a range can use the (status, scheduled_at) index that a
        // function-wrapped whereDate cannot.
        $appointments = StudentAppointment::query()
            ->where('status', 'approved')
            ->whereNull('reminder_sent_at')
            ->whereRaw('COALESCE(appointment_date, scheduled_at) >= ?', [$start])
            ->whereRaw('COALESCE(appointment_date, scheduled_at) < ?', [$end])
            ->with(['student', 'employee'])
            ->get();

        Log::info('SendAppointmentRemindersJob: sending reminders', [
            'date' => $start->toDateString(),
            'count' => $appointments->count(),
        ]);

        foreach ($appointments as $appointment) {
            $patient = $appointment->patient();

            if ($patient === null) {
                Log::warning('SendAppointmentRemindersJob: appointment has no patient record; skipping.', [
                    'appointment_id' => $appointment->id,
                ]);

                continue;
            }

            $patient->notify(new AppointmentReminderNotification($appointment));

            // Stamped immediately after dispatch so a later failure in the same
            // batch cannot cause the earlier patients to be texted twice on the
            // next hourly run.
            $appointment->forceFill(['reminder_sent_at' => now()])->save();
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Jobs\SendAppointmentRemindersJob;
use Illuminate\Console\Command;

class SendAppointmentRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders {--sync : Run synchronously instead of dispatching to queue}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send email/SMS reminders for appointments scheduled for tomorrow.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Sending appointment reminders...');

        if ($this->option('sync')) {
            (new SendAppointmentRemindersJob)->handle();
            $this->info('Appointment reminders sent synchronously.');
        } else {
            SendAppointmentRemindersJob::dispatch();
            $this->info('SendAppointmentRemindersJob dispatched to queue successfully.');
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\StudentAppointment;
use Illuminate\Console\Command;

class MarkMissedAppointmentsCommand extends Command
{
    protected $signature = 'appointments:mark-missed';

    protected $description = 'Mark approved appointments as missed 30 minutes after their scheduled time.';

    public function handle(): int
    {
        $count = StudentAppointment::query()
            ->where('status', 'approved')
            ->where('scheduled_at', '<=', now()->subMinutes(30))
            ->update(['status' => 'missed']);

        $this->info("Marked {$count} appointment(s) as missed.");

        return self::SUCCESS;
    }
}

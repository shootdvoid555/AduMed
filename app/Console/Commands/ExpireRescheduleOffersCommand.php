<?php

namespace App\Console\Commands;

use App\Jobs\ExpireRescheduleOffersJob;
use Illuminate\Console\Command;

class ExpireRescheduleOffersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:expire-reschedule-offers {--sync : Run synchronously instead of dispatching to queue}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Close unanswered reschedule offers and release the slots they were holding.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Expiring unanswered reschedule offers...');

        if ($this->option('sync')) {
            (new ExpireRescheduleOffersJob)->handle();
            $this->info('Reschedule offers expired synchronously.');
        } else {
            ExpireRescheduleOffersJob::dispatch();
            $this->info('ExpireRescheduleOffersJob dispatched to queue successfully.');
        }

        return self::SUCCESS;
    }
}

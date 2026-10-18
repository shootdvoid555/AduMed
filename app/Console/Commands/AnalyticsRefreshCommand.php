<?php

namespace App\Console\Commands;

use App\Jobs\RefreshAnalyticsJob;
use App\Services\Analytics\AnalyticsRefreshService;
use Illuminate\Console\Command;

class AnalyticsRefreshCommand extends Command
{
    protected $signature = 'analytics:refresh
        {--days=2 : Refresh patients with a consultation changed in the last N days}
        {--sync : Run now instead of queueing}';

    protected $description = 'Refresh outbreak analytics from recent consultations';

    public function handle(AnalyticsRefreshService $service): int
    {
        $days = max(1, (int) $this->option('days'));

        if ($this->option('sync')) {
            $this->info("Refreshed {$service->refreshRecent($days)} consultations.");

            return self::SUCCESS;
        }

        RefreshAnalyticsJob::dispatch($days);
        $this->info('Analytics refresh queued.');

        return self::SUCCESS;
    }
}

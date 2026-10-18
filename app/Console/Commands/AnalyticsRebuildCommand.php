<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsRefreshService;
use Illuminate\Console\Command;

class AnalyticsRebuildCommand extends Command
{
    protected $signature = 'analytics:rebuild {--force : Skip the confirmation prompt}';

    protected $description = 'Rebuild every outbreak analytics table from the live tables';

    public function handle(AnalyticsRefreshService $service): int
    {
        if (! $this->option('force') && $this->input->isInteractive()
            && ! $this->confirm('This clears and rebuilds the analytics tables. Continue?')) {
            return self::FAILURE;
        }

        $this->info("Rebuilt analytics from {$service->rebuild()} consultations.");

        return self::SUCCESS;
    }
}

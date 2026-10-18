<?php

namespace App\Jobs;

use App\Services\Analytics\AnalyticsRefreshService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RefreshAnalyticsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $days = 2, public bool $full = false) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('analytics-refresh'))->releaseAfter(60)->expireAfter(600)];
    }

    public function handle(AnalyticsRefreshService $service): void
    {
        $this->full ? $service->rebuild() : $service->refreshRecent($this->days);
    }
}

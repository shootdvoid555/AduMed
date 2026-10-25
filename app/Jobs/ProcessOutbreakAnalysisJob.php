<?php

namespace App\Jobs;

use App\Events\OutbreakThresholdExceededEvent;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessOutbreakAnalysisJob implements ShouldQueue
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
    public int $timeout = 120;

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        // Expires a minute past $timeout: if a worker is killed outright
        // mid-job, a lock with no expiry would refuse every later run.
        return [(new WithoutOverlapping('outbreak:analyze'))->expireAfter(180)];
    }

    /**
     * Execute the job.
     */
    public function handle(OutbreakAnalyticsService $outbreakService): void
    {
        Log::info('ProcessOutbreakAnalysisJob: Starting background outbreak pattern evaluation...');

        $results = $outbreakService->refreshOutbreakCache();
        $summary = $results['summary'] ?? [];
        $attackRates = $results['attack_rates'] ?? collect();

        $activeOutbreaks = $attackRates->where('is_outbreak', true);

        if ($activeOutbreaks->isNotEmpty()) {
            Log::warning('ProcessOutbreakAnalysisJob: Active outbreak thresholds exceeded!', [
                'active_outbreak_count' => $activeOutbreaks->count(),
                'highest_risk_area' => $summary['highest_risk_area'] ?? null,
            ]);

            event(new OutbreakThresholdExceededEvent($summary, $activeOutbreaks));
        } else {
            Log::info('ProcessOutbreakAnalysisJob: No active outbreak thresholds exceeded.', [
                'total_cases_7d' => $summary['total_cases_7d'] ?? 0,
            ]);
        }
    }
}

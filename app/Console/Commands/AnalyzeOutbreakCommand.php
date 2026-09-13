<?php

namespace App\Console\Commands;

use App\Jobs\ProcessOutbreakAnalysisJob;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Console\Command;

class AnalyzeOutbreakCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'outbreak:analyze {--sync : Run the analysis synchronously instead of dispatching to queue}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Analyze incoming patient data, compute attack rates per college/department, and update cached outbreak metrics.';

    /**
     * Execute the console command.
     */
    public function handle(OutbreakAnalyticsService $outbreakService): int
    {
        $this->info('Starting outbreak analytics computation...');

        if ($this->option('sync')) {
            $results = $outbreakService->refreshOutbreakCache();
            $summary = $results['summary'];
            $attackRates = $results['attack_rates'];

            $this->table(
                ['College', 'Department', 'New Cases (7d)', 'Population', 'Attack Rate (%)', 'Status'],
                $attackRates->map(fn ($row) => [
                    $row['college'],
                    $row['department'] ?? 'N/A',
                    $row['new_cases'],
                    $row['population_at_risk'],
                    $row['attack_rate'].'%',
                    $row['is_outbreak'] ? '<fg=red>OUTBREAK</>' : '<fg=green>Normal</>',
                ])
            );

            $this->info("Analysis completed. Active Outbreaks: {$summary['active_outbreaks']}, Total 7-day cases: {$summary['total_cases_7d']}");
        } else {
            ProcessOutbreakAnalysisJob::dispatch();
            $this->info('ProcessOutbreakAnalysisJob dispatched to queue successfully.');
        }

        return self::SUCCESS;
    }
}

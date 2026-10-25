<?php

namespace App\Console\Commands;

use App\Support\QueueDrain\QueueBacklog;
use App\Support\QueueDrain\QueueDrainLauncher;
use App\Support\QueueDrain\QueueWorkerProcess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Works the database queue until it is empty, bounded, with at most one
 * drain running at a time. Started by QueueDrainLauncher.
 *
 * Concurrency: a single drain, enforced by an atomic cache lock (database
 * store: unique-key insert, so it holds across web and CLI processes). A
 * second drain exits at once. The lock outlives the longest possible worker
 * run, and expires by itself if this process dies (a restart or deploy), so
 * a crash delays processing by at most LOCK_SECONDS and never blocks it for
 * good.
 *
 * Finishing, in this order, so no job is left stranded until the next
 * scheduled run:
 *   1. release the drain lock (after the last worker round);
 *   2. release the launch throttle this drain was started under — only if
 *      that launch still holds it: the release is a delete matching the
 *      owner token, so a newer launch's throttle is never cleared;
 *   3. take the final look at the queue.
 * A job queued before (3) is seen by it, and continued below. A job queued
 * after (2) gets an unthrottled launch of its own — or is throttled by a
 * newer launch whose drain has not reached its own (3) yet, and will see it.
 *
 * Work found at (3) is continued by launching one more drain, at most
 * MAX_GENERATIONS deep, so a busy queue cannot become an endless chain of
 * processes.
 *
 * Retries: a job that fails is put back with its backoff (notifications:
 * 30s, then 120s) and is not available until then, so the worker stops
 * without it. Rather than leave the retry to the next scheduled run, the
 * drain waits — not holding the lock — for a delayed job due within
 * RETRY_WAIT_SECONDS, then works the queue again; at most MAX_RETRY_WAITS
 * times. With tries=3 and backoff [30, 120] that covers every retry of a
 * transient mail-provider failure within one drain (about 2.5 minutes,
 * while the service is still awake from the request that queued it).
 * Longer delays are left to a later trigger.
 */
class DrainQueueCommand extends Command
{
    protected $signature = 'queue:drain
        {--generation=1 : How many drains deep this continuation is}
        {--launch-owner= : Owner token of the launch throttle to release when done}';

    protected $description = 'Work the database queue until empty, bounded, one drain at a time';

    public const LOCK = 'queue-drain';

    /** Longer than QueueWorkerProcess::TIMEOUT_SECONDS (450). */
    public const LOCK_SECONDS = 480;

    public const MAX_ROUNDS = 2;

    public const MAX_GENERATIONS = 3;

    public const RETRY_WAIT_SECONDS = 150;

    public const MAX_RETRY_WAITS = 2;

    public function handle(QueueWorkerProcess $worker, QueueDrainLauncher $launcher): int
    {
        $generation = max(1, (int) $this->option('generation'));
        $retryWaits = 0;

        while (true) {
            if (! $this->workRounds($worker, $generation)) {
                // The running drain will see this launch's work at its own
                // final look; just free the throttle this launch holds.
                $this->releaseLaunchThrottle();
                $this->line('Another queue drain is running.');

                return self::SUCCESS;
            }

            $this->releaseLaunchThrottle();

            $backlog = QueueBacklog::snapshot();

            Log::info('Queue drain finished.', ['generation' => $generation, ...$backlog]);

            if ($backlog['available'] > 0) {
                $this->continueElsewhere($launcher, $generation, $backlog['available']);

                return self::SUCCESS;
            }

            $dueIn = QueueBacklog::secondsUntilNextDelayed();

            if ($dueIn === null || $dueIn > self::RETRY_WAIT_SECONDS || $retryWaits >= self::MAX_RETRY_WAITS) {
                return self::SUCCESS;
            }

            $retryWaits++;
            Log::info('Queue drain waiting for a job retry.', ['generation' => $generation, 'due_in_s' => $dueIn, 'wait' => $retryWaits]);
            Sleep::for($dueIn + 1)->seconds();
        }
    }

    /**
     * Up to MAX_ROUNDS worker runs under the drain lock. False if another
     * drain holds it.
     */
    private function workRounds(QueueWorkerProcess $worker, int $generation): bool
    {
        for ($round = 1; ; $round++) {
            $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);

            if (! $lock->get()) {
                return $round > 1;
            }

            try {
                $exit = $worker->run();
            } finally {
                $lock->release();
            }

            Log::info('Queue drain round finished.', ['generation' => $generation, 'round' => $round, 'worker_exit' => $exit]);

            if ($round >= self::MAX_ROUNDS || QueueBacklog::availableCount() === 0) {
                return true;
            }
        }
    }

    private function continueElsewhere(QueueDrainLauncher $launcher, int $generation, int $available): void
    {
        if ($generation < self::MAX_GENERATIONS) {
            $launcher->launch('drain-continuation', $generation + 1);

            return;
        }

        Log::warning('Queue drain continuation limit reached; remaining jobs wait for the next trigger.', [
            'generation' => $generation,
            'available' => $available,
        ]);
    }

    private function releaseLaunchThrottle(): void
    {
        $owner = (string) $this->option('launch-owner');

        if ($owner !== '') {
            Cache::restoreLock(QueueDrainLauncher::LAUNCH_THROTTLE_KEY, $owner)->release();
        }
    }
}

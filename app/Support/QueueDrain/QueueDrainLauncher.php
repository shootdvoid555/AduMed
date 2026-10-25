<?php

namespace App\Support\QueueDrain;

use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Starts a detached `queue:drain` process (DrainQueueCommand).
 *
 * Render's free tier has no background workers and sleeps when idle, so
 * queued jobs are worked opportunistically: whenever a request or command
 * queues one (config queue.auto_drain), and on every scheduled run. The
 * queue is never worked inside the web request itself — under `artisan
 * serve` a job timeout would kill the server process — and the request
 * never waits for the drain: `setsid -f` forks it into its own session and
 * returns at once; tini (PID 1) reaps it when it ends.
 *
 * Launches are throttled to one per LAUNCH_THROTTLE_SECONDS across all
 * processes. The throttle is an owned cache lock, and its owner token goes
 * to the drain it started, which releases it — that one, and never a newer
 * launch's — when it finishes (see DrainQueueCommand for the ordering). A
 * job queued after a drain's last look at the queue therefore gets a launch
 * of its own instead of being throttled until the next scheduled run.
 */
class QueueDrainLauncher
{
    public const LAUNCH_THROTTLE_KEY = 'queue-drain:launch';

    public const LAUNCH_THROTTLE_SECONDS = 5;

    public const RETRY_DELAY_MS = 500;

    private bool $launchScheduled = false;

    /**
     * JobQueued listener: launch a drain once this request or command ends.
     * Skipped inside the drain's own worker, which will pick the job up.
     */
    public function jobQueued(JobQueued $event): void
    {
        if (! config('queue.auto_drain')
            || $this->launchScheduled
            || $event->connectionName !== 'database'
            || app()->runningConsoleCommand('queue:work', 'queue:drain')) {
            return;
        }

        $this->launchScheduled = true;

        app()->terminating(function () {
            $this->launchScheduled = false;
            $this->launch('job-queued');
        });
    }

    /**
     * @param  int  $generation  1 for a fresh drain; a drain continuing its
     *                           own unfinished work passes its own + 1.
     * @return 'launched'|'throttled'|'failed'
     */
    public function launch(string $reason, int $generation = 1): string
    {
        // Atomic across processes on the database cache store.
        $throttle = Cache::lock(self::LAUNCH_THROTTLE_KEY, self::LAUNCH_THROTTLE_SECONDS);

        if (! $throttle->get()) {
            Log::info('Queue drain launch throttled.', ['reason' => $reason, 'generation' => $generation]);

            return 'throttled';
        }

        $command = $this->command($generation, $throttle->owner());

        // One quick second try: a fork can fail momentarily (memory pressure
        // on the free instance); a missing binary fails both times.
        $error = $this->trySpawn($command);
        if ($error !== null) {
            Sleep::for(self::RETRY_DELAY_MS)->milliseconds();
            $error = $this->trySpawn($command);
        }

        if ($error !== null) {
            // Nothing started, so nothing will release it: free the throttle
            // for the next attempt. The jobs stay queued, nothing is lost —
            // but they now wait for the next queued job or scheduled run,
            // so this is an error, not a warning.
            $throttle->release();
            Log::error('Queue drain launch failed; queued jobs wait for the next trigger.', [
                'reason' => $reason,
                'error' => $error,
                'available' => QueueBacklog::availableCount(),
            ]);

            return 'failed';
        }

        Log::info('Queue drain launched.', ['reason' => $reason, 'generation' => $generation]);

        return 'launched';
    }

    /**
     * An argument vector, never a shell string: nothing here is interpolated
     * into a command line. The owner token is a random alphanumeric string.
     *
     * @return list<string>
     */
    public function command(int $generation, string $launchOwner): array
    {
        return [
            'setsid', '-f', PHP_BINARY, base_path('artisan'), 'queue:drain',
            '--generation='.$generation,
            '--launch-owner='.$launchOwner,
        ];
    }

    /**
     * @param  list<string>  $command
     * @return string|null why it failed (no detail that could carry a secret), or null
     */
    private function trySpawn(array $command): ?string
    {
        try {
            return $this->spawn($command) ? null : 'non-zero exit';
        } catch (\Throwable $e) {
            return class_basename($e);
        }
    }

    /**
     * @param  list<string>  $command
     */
    protected function spawn(array $command): bool
    {
        // stderr goes to the service log: the drain's log lines
        // (LOG_CHANNEL=stderr) and the worker's per-job lines (class names
        // and timings). stdout is discarded.
        $stderr = fopen('php://stderr', 'w');

        // Failure is reported through the return value and logged by
        // launch(); the warning would only duplicate it.
        $process = @proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => $stderr ?: ['file', '/dev/null', 'w'],
        ], $pipes, base_path());

        if (! is_resource($process)) {
            return false;
        }

        // `setsid -f` exits as soon as it has forked, so this does not wait
        // for the drain.
        return proc_close($process) === 0;
    }
}

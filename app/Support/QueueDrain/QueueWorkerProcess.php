<?php

namespace App\Support\QueueDrain;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * One bounded `queue:work` run, in a child process so that DrainQueueCommand
 * survives (and releases its lock) when the worker kills itself on a job
 * timeout.
 */
class QueueWorkerProcess
{
    /**
     * --max-time is only checked between jobs, so the slowest case is a job
     * starting just before it with the longest $timeout (300s).
     */
    public const ARGUMENTS = [
        'queue:work', 'database',
        '--stop-when-empty',
        '--max-time=120',
        '--max-jobs=50',
        '--tries=3',
        '--backoff=30',
        '--timeout=60',
        '--sleep=1',
    ];

    /** Hard stop for the child: 120s max-time + 300s longest job + margin. */
    public const TIMEOUT_SECONDS = 450;

    public const TIMED_OUT = 124;

    public function run(): int
    {
        $process = new Process([PHP_BINARY, base_path('artisan'), ...self::ARGUMENTS], base_path(), null, null, self::TIMEOUT_SECONDS);

        try {
            // Worker output is job class names and timings, never payloads.
            return $process->run(fn (string $type, string $buffer) => fwrite(STDERR, $buffer));
        } catch (ProcessTimedOutException) {
            return self::TIMED_OUT;
        }
    }
}

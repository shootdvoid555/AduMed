<?php

namespace App\Support\QueueDrain;

use Illuminate\Support\Facades\DB;

/**
 * Aggregate queue health for logs and the scheduled-run response. Counts and
 * ages only: payloads are never read.
 */
class QueueBacklog
{
    /**
     * @return array{pending: int, available: int, oldest_pending_age_s: int|null, reserved: int, failed_24h: int}
     */
    public static function snapshot(): array
    {
        $jobs = DB::table(config('queue.connections.database.table', 'jobs'));
        $now = now()->getTimestamp();
        $oldest = (clone $jobs)->min('created_at');

        return [
            'pending' => (clone $jobs)->count(),
            'available' => self::availableCount(),
            'oldest_pending_age_s' => $oldest === null ? null : max(0, $now - (int) $oldest),
            'reserved' => (clone $jobs)->whereNotNull('reserved_at')->count(),
            'failed_24h' => DB::table(config('queue.failed.table', 'failed_jobs'))
                ->where('failed_at', '>=', now()->subDay())
                ->count(),
        ];
    }

    /** Jobs a worker could take right now. */
    public static function availableCount(): int
    {
        return DB::table(config('queue.connections.database.table', 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->getTimestamp())
            ->count();
    }

    /**
     * Seconds until the next job waiting out a retry backoff (or any delay)
     * becomes available, or null if none is waiting.
     */
    public static function secondsUntilNextDelayed(): ?int
    {
        $next = DB::table(config('queue.connections.database.table', 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '>', now()->getTimestamp())
            ->min('available_at');

        return $next === null ? null : max(0, (int) $next - now()->getTimestamp());
    }
}

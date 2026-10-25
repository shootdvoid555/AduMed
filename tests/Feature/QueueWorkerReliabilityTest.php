<?php

use App\Jobs\ExpireRescheduleOffersJob;
use App\Jobs\NotifySlotClosureCancellationsJob;
use App\Jobs\ProcessOutbreakAnalysisJob;
use App\Jobs\RefreshAnalyticsJob;
use App\Jobs\SendAppointmentRemindersJob;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/*
 * A worker killed mid-job (a free-tier restart or deploy, a job timeout) or
 * a scheduler killed mid-task must not leave a lock that blocks every later
 * run, and no job may outlive the queue's retry_after, or a second worker
 * picks it up while it is still running.
 */

function overlapLock(object $job): WithoutOverlapping
{
    $lock = collect($job->middleware())->first(fn ($m) => $m instanceof WithoutOverlapping);
    expect($lock)->not->toBeNull();

    return $lock;
}

it('gives every job overlap lock an expiry past the job timeout', function (object $job, int $expiry) {
    $lock = overlapLock($job);

    expect($lock->expiresAfter)->toBe($expiry)
        ->and($lock->expiresAfter)->toBeGreaterThan($job->timeout);
})->with([
    'reminders' => [fn () => new SendAppointmentRemindersJob, 100],
    'reschedule-offer expiry' => [fn () => new ExpireRescheduleOffersJob, 100],
    'outbreak analysis' => [fn () => new ProcessOutbreakAnalysisJob, 180],
    'analytics refresh' => [fn () => new RefreshAnalyticsJob, 600],
]);

function scheduledEvent(string $command): Event
{
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $e) => str_contains((string) $e->command, $command));
    expect($event)->not->toBeNull();

    return $event;
}

it('keeps each scheduled task on its interval, single-server and non-overlapping with a bounded lock', function (string $command, string $cron, int $lockMinutes) {
    $event = scheduledEvent($command);

    expect($event->expression)->toBe($cron)
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->expiresAt)->toBe($lockMinutes);
})->with([
    ['analytics:refresh', '*/30 * * * *', 30],
    ['outbreak:analyze', '*/30 * * * *', 30],
    ['appointments:send-reminders', '0 * * * *', 60],
    ['appointments:expire-reschedule-offers', '0 * * * *', 60],
    ['appointments:mark-missed', '*/5 * * * *', 10],
]);

it('sets retry_after above the longest job timeout and the drain worker timeout', function () {
    $longest = max(
        (new RefreshAnalyticsJob)->timeout,
        (new ProcessOutbreakAnalysisJob)->timeout,
        (new SendAppointmentRemindersJob)->timeout,
        (new ExpireRescheduleOffersJob)->timeout,
        (new ReflectionClass(NotifySlotClosureCancellationsJob::class))->getProperty('timeout')->getDefaultValue(),
        60, // --timeout in QueueWorkerProcess::ARGUMENTS, for jobs without their own
    );

    preg_match_all('/- key: DB_QUEUE_RETRY_AFTER\s*\n\s*value:\s*(\d+)/', file_get_contents(base_path('render.yaml')), $m);

    expect($m[1])->toHaveCount(1)
        ->and((int) $m[1][0])->toBeGreaterThan($longest)
        ->and(file_get_contents(base_path('render.yaml')))->not->toContain('type: worker');
});

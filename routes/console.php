<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Safety net behind the on-completion hook: re-syncs recent consultations and
// the registered-account populations. Queued, so it rides the existing worker.
Schedule::command('analytics:refresh')
    ->everyThirtyMinutes()
    ->timezone('Asia/Manila')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

Schedule::command('outbreak:analyze')
    ->everyThirtyMinutes()
    ->timezone('Asia/Manila')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Hourly rather than daily: the external cron pinger (GitHub Actions) skews by
// 5-20 minutes, so a dailyAt() window is frequently missed entirely. The job is
// idempotent via student_appointments.reminder_sent_at, so re-running is free.
Schedule::command('appointments:send-reminders')
    ->hourly()
    ->timezone('Asia/Manila')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Hourly for the same reason as the reminders above: the external cron pinger
// skews, and an offer holds its slot against every other booking until it is
// closed, so a missed daily window strands that slot for another 24 hours.
Schedule::command('appointments:expire-reschedule-offers')
    ->hourly()
    ->timezone('Asia/Manila')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

Schedule::command('appointments:mark-missed')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-failed --hours=168')
    ->weekly()
    ->timezone('Asia/Manila');

// Semaphore is prepaid and reports an empty balance as a 200 with an error
// body, so running out looks exactly like messages quietly not arriving.
Schedule::command('sms:check-balance')
    ->dailyAt('08:00')
    ->timezone('Asia/Manila');

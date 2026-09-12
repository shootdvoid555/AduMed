<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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

Schedule::command('queue:prune-failed --hours=168')
    ->weekly()
    ->timezone('Asia/Manila');

// Semaphore is prepaid and reports an empty balance as a 200 with an error
// body, so running out looks exactly like messages quietly not arriving.
Schedule::command('sms:check-balance')
    ->dailyAt('08:00')
    ->timezone('Asia/Manila');

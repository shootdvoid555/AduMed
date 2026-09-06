<?php

namespace App\Providers;

use App\Events\OutbreakThresholdExceededEvent;
use App\Listeners\NotifyClinicAdminsOfOutbreak;
use App\Notifications\Channels\SmsChannel;
use App\Services\Sms\LogSmsProvider;
use App\Services\Sms\SmsProvider;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Placeholder binding — swap for a real provider (e.g. Semaphore, Twilio)
        // once one is chosen; nothing else in the app needs to change.
        $this->app->bind(SmsProvider::class, LogSmsProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Dispatcher $events): void
    {
        Vite::prefetch(concurrency: 3);

        $events->listen(OutbreakThresholdExceededEvent::class, NotifyClinicAdminsOfOutbreak::class);

        Notification::extend('sms', fn ($app) => $app->make(SmsChannel::class));
    }
}

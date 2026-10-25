<?php

namespace App\Providers;

use App\Events\OutbreakThresholdExceededEvent;
use App\Listeners\NotifyClinicAdminsOfOutbreak;
use App\Models\StudentAppointment;
use App\Notifications\Channels\SmsChannel;
use App\Observers\StudentAppointmentAnalyticsObserver;
use App\Services\Sms\LogSmsProvider;
use App\Services\Sms\NullSmsProvider;
use App\Services\Sms\SemaphoreSmsProvider;
use App\Services\Sms\SmsProvider;
use App\Support\QueueDrain\QueueDrainLauncher;
use Illuminate\Events\Dispatcher;
use Illuminate\Queue\Events\JobQueued;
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
        // Singleton: it remembers whether this process already has a drain
        // launch pending.
        $this->app->singleton(QueueDrainLauncher::class);

        // Driver selected by SMS_PROVIDER. Note the default arm rather than an
        // explicit 'log' arm: a typo'd env value degrades to logging instead of
        // crashing every notification the app tries to send.
        $this->app->singleton(SmsProvider::class, fn ($app): SmsProvider => match (config('services.sms.provider')) {
            'semaphore' => $app->make(SemaphoreSmsProvider::class),
            'null' => $app->make(NullSmsProvider::class),
            default => $app->make(LogSmsProvider::class),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Dispatcher $events): void
    {
        Vite::prefetch(concurrency: 3);

        $events->listen(OutbreakThresholdExceededEvent::class, NotifyClinicAdminsOfOutbreak::class);

        Notification::extend('sms', fn ($app) => $app->make(SmsChannel::class));

        StudentAppointment::observe(StudentAppointmentAnalyticsObserver::class);

        // Free tier, no worker: work queued jobs as soon as they are queued
        // (see QueueDrainLauncher). A no-op unless QUEUE_AUTO_DRAIN is set.
        $events->listen(JobQueued::class, fn (JobQueued $event) => $this->app->make(QueueDrainLauncher::class)->jobQueued($event));
    }
}

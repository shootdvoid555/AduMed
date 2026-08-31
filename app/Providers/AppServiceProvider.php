<?php

namespace App\Providers;

use App\Events\OutbreakThresholdExceededEvent;
use App\Listeners\NotifyClinicAdminsOfOutbreak;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Dispatcher $events): void
    {
        Vite::prefetch(concurrency: 3);

        $events->listen(OutbreakThresholdExceededEvent::class, NotifyClinicAdminsOfOutbreak::class);
    }
}

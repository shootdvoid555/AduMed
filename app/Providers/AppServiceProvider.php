<?php

namespace App\Providers;

use App\Events\OutbreakThresholdExceededEvent;
use App\Listeners\NotifyClinicAdminsOfOutbreak;
use App\Models\StudentAppointment;
use App\Observers\StudentAppointmentAnalyticsObserver;
use App\Support\Auth\PasswordPolicy;
use App\Support\Auth\PwnedPasswordsVerifier;
use App\Support\QueueDrain\QueueDrainLauncher;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Resend\Client as ResendClient;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;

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

        // extend(), not singleton(): the validation provider is deferred and
        // would replace a binding made here when it loads.
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new PwnedPasswordsVerifier(
            $app->make(HttpFactory::class),
            PwnedPasswordsVerifier::TIMEOUT_SECONDS,
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Dispatcher $events): void
    {
        Vite::prefetch(concurrency: 3);

        Password::defaults(fn () => PasswordPolicy::rule());

        $events->listen(OutbreakThresholdExceededEvent::class, NotifyClinicAdminsOfOutbreak::class);

        $this->registerResendTransport();

        StudentAppointment::observe(StudentAppointmentAnalyticsObserver::class);

        // Free tier, no worker: work queued jobs as soon as they are queued
        // (see QueueDrainLauncher). A no-op unless QUEUE_AUTO_DRAIN is set.
        $events->listen(JobQueued::class, fn (JobQueued $event) => $this->app->make(QueueDrainLauncher::class)->jobQueued($event));
    }

    /**
     * The stock `resend` mail transport, built from the same official classes
     * (resend/resend-php through Laravel's ResendTransport), but with HTTP
     * timeouts: Resend::client() creates its Guzzle client with none, and
     * account emails are now sent during the request. A timeout surfaces as a
     * failed send, which callers log and report; it is not retried, since the
     * provider may have accepted the message.
     */
    private function registerResendTransport(): void
    {
        Mail::extend('resend', fn (array $config) => new ResendTransport(new ResendClient(new HttpTransporter(
            new GuzzleClient([
                'timeout' => config('services.resend.timeout'),
                'connect_timeout' => config('services.resend.connect_timeout'),
            ]),
            BaseUri::from(getenv('RESEND_BASE_URL') ?: 'api.resend.com'),
            Headers::withAuthorization(ApiKey::from((string) ($config['key'] ?? config('services.resend.key')))),
        ))));
    }
}

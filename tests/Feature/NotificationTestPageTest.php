<?php

use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\PatientAccountCreatedNotification;
use App\Support\NotificationSamples;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('is closed to guests', function () {
    $this->get(route('clinical.notifications.test'))->assertRedirect(route('login'));
});

it('shows the sample list and the live delivery config to staff', function () {
    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->get(route('clinical.notifications.test'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicStaff/NotificationTest')
            ->has('samples.account-created')
            // phpunit.xml pins these, which is exactly what the panel should report.
            ->where('delivery.mail.mailer', 'array')
            ->where('delivery.sms.driver', 'log')
        );
});

it('sends the chosen sample on the chosen channels', function () {
    Notification::fake();

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'phone' => '09171234567',
            'sample' => 'account-created',
            'channels' => ['mail', 'sms'],
        ])
        ->assertRedirect(route('clinical.notifications.test'))
        ->assertSessionHas('testNotificationResult.results.0.ok', true)
        ->assertSessionHas('testNotificationResult.results.1.ok', true);

    // One sendNow per channel, so the fake records two — the recipient still
    // gets exactly one email and one text.
    Notification::assertCount(2);
    Notification::assertSentTo(
        NotificationSamples::build(null, null)['patient'],
        PatientAccountCreatedNotification::class,
        fn ($notification, array $channels) => $channels === ['mail'],
    );
    Notification::assertSentTo(
        NotificationSamples::build(null, null)['patient'],
        PatientAccountCreatedNotification::class,
        fn ($notification, array $channels) => $channels === ['sms'],
    );
});

it('sends nothing else when one sample is picked', function () {
    Notification::fake();

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'sample' => 'appointment-reminder',
            'channels' => ['mail'],
        ]);

    Notification::assertCount(1);
    Notification::assertSentTimes(AppointmentReminderNotification::class, 1);
});

/**
 * A channel with no target would send silently nowhere and look like a success,
 * which is the one outcome this page exists to rule out.
 */
it('rejects a channel with no target to send to', function () {
    Notification::fake();

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'sample' => 'account-created',
            'channels' => ['mail', 'sms'],
        ])
        ->assertSessionHasErrors('phone');

    Notification::assertNothingSent();
});

it('rejects an unknown sample key', function () {
    Notification::fake();

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'sample' => 'acount-created',
            'channels' => ['mail'],
        ])
        ->assertSessionHasErrors('sample');

    Notification::assertNothingSent();
});

/**
 * The email goes out before the SMS throws, so a single verdict for the whole
 * send reported an already-delivered email as failed.
 */
it('reports each channel separately when only one of them fails', function () {
    config()->set('services.sms.provider', 'semaphore');
    config()->set('services.sms.api_key', 'test-key');
    config()->set('services.sms.allowlist', null);
    Http::fake(['https://api.semaphore.co/*' => Http::response('Too Many Attempts.', 429)]);

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'phone' => '09171234567',
            'sample' => 'appointment-rescheduled',
            'channels' => ['mail', 'sms'],
        ])
        ->assertSessionHas('testNotificationResult.results.0.channel', 'mail')
        ->assertSessionHas('testNotificationResult.results.0.ok', true)
        ->assertSessionHas('testNotificationResult.results.1.channel', 'sms')
        ->assertSessionHas('testNotificationResult.results.1.ok', false);
});

it('flags a send that was accepted but suppressed by the allowlist', function () {
    config()->set('services.sms.provider', 'semaphore');
    config()->set('services.sms.api_key', 'test-key');
    config()->set('services.sms.allowlist', '09991234567');

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'phone' => '09171234567',
            'sample' => 'appointment-reminder',
            'channels' => ['sms'],
        ])
        ->assertSessionHas('testNotificationResult.results.0.ok', true)
        ->assertSessionHas(
            'testNotificationResult.results.0.message',
            fn (?string $m): bool => str_contains((string) $m, 'not on SMS_ALLOWLIST'),
        );
});

it('warns that the log driver delivered nothing', function () {
    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'phone' => '09171234567',
            'sample' => 'appointment-reminder',
            'channels' => ['sms'],
        ])
        ->assertSessionHas(
            'testNotificationResult.results.0.message',
            fn (?string $m): bool => str_contains((string) $m, 'no text was actually sent'),
        );
});

/**
 * The balance call shares a per-IP rate limit with real patient SMS, so a page
 * load must not spend it. Fetching it per render is what throttled the deploy.
 */
it('fetches the Semaphore balance once across repeated page loads', function () {
    config()->set('services.sms.provider', 'semaphore');
    config()->set('services.sms.api_key', 'test-key');
    Http::fake(['https://api.semaphore.co/*' => Http::response(['credit_balance' => 1010], 200)]);

    $staff = staffUser(\App\Support\Rbac\Role::SUPER_ADMIN);
    $this->actingAs($staff)->get(route('clinical.notifications.test'))->assertOk();
    $this->actingAs($staff)->get(route('clinical.notifications.test'))->assertOk();

    Http::assertSentCount(1);
});

it('never leaks a raw exception message when Semaphore is unreachable', function () {
    config()->set('services.sms.provider', 'semaphore');
    config()->set('services.sms.api_key', 'test-key');
    Http::fake(['https://api.semaphore.co/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection to internal-host-10.0.0.5 timed out after 5000ms')]);

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->get(route('clinical.notifications.test'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('delivery.sms.balance.balance', null)
            ->where('delivery.sms.balance.error', 'could not reach Semaphore — connection error.')
            ->etc()
        );
});

it('never leaks a raw exception message when a notification send throws', function () {
    Mail::shouldReceive('mailer')->andReturnSelf();
    Mail::shouldReceive('send')->andThrow(new \Exception('SMTP connection to internal-mail-01.internal timed out'));

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'sample' => 'account-created',
            'channels' => ['mail'],
        ])
        ->assertSessionHas('testNotificationResult.results.0.channel', 'mail')
        ->assertSessionHas('testNotificationResult.results.0.ok', false)
        ->assertSessionHas(
            'testNotificationResult.results.0.message',
            fn (?string $m): bool => $m === 'Send failed — check the server logs for details.'
                && ! str_contains((string) $m, 'internal-mail-01'),
        );
});

it('reports why the balance is missing instead of a bare unavailable', function () {
    config()->set('services.sms.provider', 'semaphore');
    config()->set('services.sms.api_key', 'test-key');
    Http::fake(['https://api.semaphore.co/*' => Http::response('Too Many Attempts.', 429)]);

    $this->actingAs(staffUser(\App\Support\Rbac\Role::SUPER_ADMIN))
        ->get(route('clinical.notifications.test'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('delivery.sms.balance.balance', null)
            ->where('delivery.sms.balance.error', fn (string $e): bool => str_contains($e, 'rate-limited'))
            ->etc()
        );
});

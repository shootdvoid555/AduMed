<?php

use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\PatientAccountCreatedNotification;
use App\Support\NotificationSamples;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('is closed to guests', function () {
    $this->get(route('clinical.notifications.test'))->assertRedirect(route('login'));
});

it('shows the sample list and the live delivery config to staff', function () {
    $this->actingAs(User::factory()->create())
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

    $this->actingAs(User::factory()->create())
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'phone' => '09171234567',
            'sample' => 'account-created',
            'channels' => ['mail', 'sms'],
        ])
        ->assertRedirect(route('clinical.notifications.test'))
        ->assertSessionHas('testNotificationResult.ok', true);

    Notification::assertCount(1);
    Notification::assertSentTo(
        NotificationSamples::build(null, null)['patient'],
        PatientAccountCreatedNotification::class,
        fn ($notification, array $channels) => $channels === ['mail', 'sms'],
    );
});

it('sends nothing else when one sample is picked', function () {
    Notification::fake();

    $this->actingAs(User::factory()->create())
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

    $this->actingAs(User::factory()->create())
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

    $this->actingAs(User::factory()->create())
        ->post(route('clinical.notifications.test.send'), [
            'email' => 'staff@example.com',
            'sample' => 'acount-created',
            'channels' => ['mail'],
        ])
        ->assertSessionHasErrors('sample');

    Notification::assertNothingSent();
});

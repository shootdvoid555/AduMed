<?php

use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Notification;

/**
 * --only lets a go-live check on Render send one email instead of five.
 */
it('sends only the requested sample', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com',
        '--only' => 'account-created',
    ])->assertSuccessful();

    Notification::assertCount(1);
    Notification::assertSentTimes(PatientAccountCreatedNotification::class, 1);
});

it('sends every sample when --only is omitted', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com',
    ])->assertSuccessful();

    Notification::assertCount(5);
});

it('rejects an unknown sample key without sending anything', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com',
        '--only' => 'acount-created',
    ])->assertFailed();

    Notification::assertNothingSent();
});

it('refuses a target that is not an email address', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => '09171234567',
    ])->assertFailed();

    Notification::assertNothingSent();
});

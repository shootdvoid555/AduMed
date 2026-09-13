<?php

use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Notification;

/**
 * On a live provider each extra sample is a billed SMS, so --only is what makes
 * a go-live check on Render cost one message instead of five.
 */
it('sends only the requested sample', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com,09171234567',
        '--only' => 'account-created',
    ])->assertSuccessful();

    Notification::assertCount(1);
    Notification::assertSentTimes(PatientAccountCreatedNotification::class, 1);
});

it('sends every sample when --only is omitted', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com,09171234567',
    ])->assertSuccessful();

    Notification::assertCount(5);
});

it('rejects an unknown sample key without sending anything', function () {
    Notification::fake();

    $this->artisan('notifications:test', [
        '--to' => 'sample@example.com,09171234567',
        '--only' => 'acount-created',
    ])->assertFailed();

    Notification::assertNothingSent();
});

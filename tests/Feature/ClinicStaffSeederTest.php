<?php

use App\Models\User;
use Database\Seeders\ClinicStaffSeeder;

/**
 * Guards against a regression found during the email-encryption review:
 * ClinicStaffSeeder used to match User::updateOrCreate() on the raw `email`
 * column, which is encrypted (non-deterministic ciphertext per write) —
 * matching on it never finds the existing row, so a reseed created a
 * duplicate user every run and eventually crashed on the email_hash unique
 * constraint. It now matches on email_hash instead.
 */
it('is idempotent: reseeding does not duplicate or crash on existing staff users', function () {
    (new ClinicStaffSeeder)->run();

    expect(User::count())->toBe(5);

    (new ClinicStaffSeeder)->run();

    expect(User::count())->toBe(5)
        ->and(User::where('email_hash', \App\Support\EmailHash::hash('superadmin@clinic.com'))->count())->toBe(1);
});

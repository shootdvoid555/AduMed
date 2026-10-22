<?php

use App\Models\ClinicStaff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('reports no orphans on a clean database', function () {
    $this->artisan('patients:detect-orphaned')
        ->assertExitCode(0)
        ->expectsOutputToContain('No orphaned patient records found.');
});

it('detects an orphaned password-reset reference and never reports clinic staff', function () {
    // patient_password_reset_codes has no FK to employees/students (unlike
    // every other dependent table, which cascadeOnDelete's), so this is the
    // one place a real orphan can exist: inserted directly, no employee row
    // behind it.
    DB::table('patient_password_reset_codes')->insert([
        'patient_type' => 'employee',
        'patient_number' => 900201,
        'code_hash' => 'irrelevant',
        'expires_at' => now()->addMinutes(10),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $staffCountBefore = ClinicStaff::count();
    $userCountBefore = User::count();

    $this->artisan('patients:detect-orphaned')
        ->assertExitCode(1)
        ->expectsOutputToContain('900201')
        ->expectsOutputToContain('orphaned reference');

    // The command must never touch or report on clinic staff accounts.
    expect(ClinicStaff::count())->toBe($staffCountBefore);
    expect(User::count())->toBe($userCountBefore);
});

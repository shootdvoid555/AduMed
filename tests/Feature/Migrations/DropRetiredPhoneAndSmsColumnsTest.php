<?php

use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Support\Rbac\Permission;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises database/migrations/2026_10_26_000000_drop_retired_phone_and_sms_columns.php
 * on the suite's in-memory SQLite database, where RefreshDatabase has already
 * applied it.
 */
function loadDropRetiredPhoneMigration(): object
{
    return require base_path('database/migrations/2026_10_26_000000_drop_retired_phone_and_sms_columns.php');
}

it('leaves no phone or SMS opt-out column behind', function () {
    foreach (['users', 'students', 'employees'] as $table) {
        expect(Schema::hasColumn($table, 'phone'))->toBeFalse();
    }

    foreach (['students', 'employees'] as $table) {
        expect(Schema::hasColumn($table, 'sms_opt_out'))->toBeFalse()
            ->and(Schema::hasColumn($table, 'email_opt_out'))->toBeTrue();
    }
});

it('removes stale api_testing overrides and keeps every other override', function () {
    $staff = ClinicStaff::query()->where('user_id', staffUser()->id)->sole();
    ClinicStaffPermission::create(['clinic_staff_id' => $staff->id, 'permission_key' => 'api_testing', 'granted' => true]);
    ClinicStaffPermission::create(['clinic_staff_id' => $staff->id, 'permission_key' => Permission::STAFF_MANAGEMENT, 'granted' => true]);

    // Safe to run again: the column drops are guarded.
    loadDropRetiredPhoneMigration()->up();

    expect(ClinicStaffPermission::query()->pluck('permission_key')->all())->toBe([Permission::STAFF_MANAGEMENT]);
});

it('recreates the columns, empty, on rollback', function () {
    $migration = loadDropRetiredPhoneMigration();

    $migration->down();

    expect(Schema::hasColumn('users', 'phone'))->toBeTrue()
        ->and(Schema::hasColumn('students', 'phone'))->toBeTrue()
        ->and(Schema::hasColumn('employees', 'sms_opt_out'))->toBeTrue();

    $migration->up();

    expect(Schema::hasColumn('students', 'phone'))->toBeFalse()
        ->and(Schema::hasColumn('employees', 'sms_opt_out'))->toBeFalse();
});

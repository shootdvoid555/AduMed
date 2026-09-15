<?php

use App\Models\ClinicAvailability;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Inertia\Testing\AssertableInertia as Assert;

function globalStaffUser(string $role = Role::DIRECTOR): \App\Models\User
{
    $user = \App\Models\User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'GLOBAL-'.$user->id,
        'position' => 'Staff',
        'role' => $role,
        'is_active' => true,
        'clinic_branch' => null,
    ]);

    return $user;
}

function branchScopedStaffUser(string $branch = 'SV', string $role = Role::NURSE): \App\Models\User
{
    $user = \App\Models\User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'SCOPED-'.$user->id,
        'position' => 'Staff',
        'role' => $role,
        'is_active' => true,
        'clinic_branch' => $branch,
    ]);

    return $user;
}

function revokePermission(\App\Models\User $user, string $permission): void
{
    ClinicStaffPermission::create([
        'clinic_staff_id' => $user->clinicStaff->id,
        'permission_key' => $permission,
        'granted' => false,
    ]);
}

function grantPermission(\App\Models\User $user, string $permission): void
{
    ClinicStaffPermission::create([
        'clinic_staff_id' => $user->clinicStaff->id,
        'permission_key' => $permission,
        'granted' => true,
    ]);
}

it('lets a global-access staff member with the permission filter the master schedule page by branch', function () {
    $user = globalStaffUser(Role::DIRECTOR);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule', ['branch' => 'ST']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', true)
            ->where('clinicBranch', 'ST')
        );
});

it('does not let a global-access staff member without the permission filter the master schedule page by branch', function () {
    $user = globalStaffUser(Role::DIRECTOR);
    revokePermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule', ['branch' => 'ST']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', false)
            ->where('clinicBranch', null)
        );
});

it('keeps branch-scoped staff locked to their own branch without the filter permission', function () {
    $user = branchScopedStaffUser('SV');

    $this->actingAs($user)
        ->get(route('clinic.master.schedule', ['branch' => 'ST']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', false)
            ->where('clinicBranch', 'SV')
        );
});

it('lets a branch-scoped staff member with the permission toggle to a different branch', function () {
    $user = branchScopedStaffUser('SV');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule', ['branch' => 'ST']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', true)
            ->where('clinicBranch', 'ST')
        );
});

it('defaults a permitted branch-scoped staff member to their own branch when no branch is requested', function () {
    $user = branchScopedStaffUser('SV');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', true)
            ->where('clinicBranch', 'SV')
        );
});

it('lets a global-access staff member with the permission scope availability writes to a branch', function () {
    $user = globalStaffUser(Role::DIRECTOR);

    $this->actingAs($user)
        ->postJson('/clinic/availabilities', [
            'date' => now()->addDay()->toDateString(),
            'is_open' => true,
            'slots' => ['09:00'],
        ] + [])
        ->assertOk();

    // Explicit branch param, scoped write.
    $this->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDays(2)->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ]);

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeTrue();
});

it('ignores the branch query param on availability writes for a global-access staff member without the permission', function () {
    $user = globalStaffUser(Role::DIRECTOR);
    revokePermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertOk();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeFalse();
    expect(ClinicAvailability::query()->whereNull('clinic_branch')->exists())->toBeTrue();
});

it('lets a branch-scoped staff member with the permission write availability to another branch', function () {
    $user = branchScopedStaffUser('SV');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertOk();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeTrue();
});

it('ignores the branch query param on availability writes for a branch-scoped staff member without the permission', function () {
    $user = branchScopedStaffUser('SV');

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertOk();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeFalse();
    expect(ClinicAvailability::query()->where('clinic_branch', 'SV')->exists())->toBeTrue();
});

it('still enforces the base clinic_master_schedule permission on the master schedule route', function () {
    // Physician role has neither CLINIC_MASTER_SCHEDULE nor the branch filter permission.
    $user = staffUser(Role::PHYSICIAN);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule'))
        ->assertForbidden();
});

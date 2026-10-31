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

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDays(2)->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertOk();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeTrue();
});

it('rejects opening slots without a selected Clinic Satellite', function () {
    $user = globalStaffUser(Role::DIRECTOR);

    $this->actingAs($user)->postJson('/clinic/availabilities', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertStatus(422);

    $this->postJson('/clinic/availabilities/bulk', [
        'updates' => [['date' => now()->addDay()->toDateString(), 'is_open' => true, 'slots' => ['09:00']]],
    ])->assertStatus(422);

    expect(ClinicAvailability::query()->count())->toBe(0);
});

it('ignores the branch query param on availability writes for a global-access staff member without the permission', function () {
    $user = globalStaffUser(Role::DIRECTOR);
    revokePermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertStatus(422);

    expect(ClinicAvailability::query()->count())->toBe(0);
});

// The branch filter is view-only: writing another branch's availability
// needs CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT (ScheduleBranchManagementTest).
it('does not let the branch filter alone write availability to another branch', function () {
    $user = branchScopedStaffUser('SV');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertForbidden();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST')->exists())->toBeFalse();
});

// Refused rather than silently redirected to the caller's own branch, so a
// write meant for another branch can never land on (and reject bookings in)
// the wrong one.
it('refuses an availability write naming another branch for a branch-scoped staff member without the permission', function () {
    $user = branchScopedStaffUser('SV');

    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertForbidden();

    expect(ClinicAvailability::query()->count())->toBe(0);
});

it('ignores the branch query param on the schedule snapshot endpoint for a branch-scoped staff member without the permission', function () {
    $user = branchScopedStaffUser('SV');

    $svStudent = \App\Models\Student::create([
        'student_number' => 9001, 'first_name' => 'SV', 'last_name' => 'Student', 'password' => 'password', 'is_enrolled' => true,
    ]);
    $stStudent = \App\Models\Student::create([
        'student_number' => 9002, 'first_name' => 'ST', 'last_name' => 'Student', 'password' => 'password', 'is_enrolled' => true,
    ]);
    \App\Models\StudentAppointment::create(['student_number' => $svStudent->student_number, 'status' => 'pending', 'clinic_branch' => 'SV']);
    \App\Models\StudentAppointment::create(['student_number' => $stStudent->student_number, 'status' => 'pending', 'clinic_branch' => 'ST']);

    $response = $this->actingAs($user)
        ->getJson('/clinic/schedule/snapshot?branch=ST')
        ->assertOk();

    expect($response->json('summary.pendingRequests'))->toBe(1);
});

/**
 * Creates SV/ST availability rows on fixed, distinct dates (stored at
 * midnight, mirroring how the app itself always writes dates via
 * Carbon::parse(...)->toDateString() before saving) and returns the date
 * strings so the read-endpoint tests can look up each day's entry by key
 * without fighting Carbon/SQLite time-of-day drift.
 *
 * @return array{svDate: string, stDate: string}
 */
function seedSvAndStAvailability(): array
{
    $svDate = now()->addDays(5)->toDateString();
    $stDate = now()->addDays(6)->toDateString();
    // One day past $stDate: indexAvailabilities compares the raw "end" string
    // against a stored "Y-m-d 00:00:00" value, so landing exactly on the
    // boundary date would lexically exclude that row. Not the thing under
    // test here, so just steer clear of it.
    $rangeEnd = now()->addDays(7)->toDateString();

    ClinicAvailability::create(['date' => $svDate, 'is_open' => true, 'slots' => ['09:00' => true], 'clinic_branch' => 'SV']);
    ClinicAvailability::create(['date' => $stDate, 'is_open' => true, 'slots' => ['11:00' => true], 'clinic_branch' => 'ST']);

    return ['svDate' => $svDate, 'stDate' => $stDate, 'rangeEnd' => $rangeEnd];
}

it('scopes the availabilities read endpoint to only the caller own branch when the permission is revoked', function () {
    $user = branchScopedStaffUser('SV');
    ['svDate' => $svDate, 'stDate' => $stDate, 'rangeEnd' => $rangeEnd] = seedSvAndStAvailability();

    $response = $this->actingAs($user)
        ->getJson("/clinic/availabilities?start={$svDate}&end={$rangeEnd}&branch=ST")
        ->assertOk();

    $byDate = collect($response->json())->keyBy('date');

    expect($byDate[$svDate]['is_open'])->toBeTrue();
    expect($byDate[$stDate]['is_open'])->toBeFalse();
});

it('does not narrow the read endpoints to a single branch for a global-access staff member without the permission', function () {
    $user = globalStaffUser(Role::DIRECTOR);
    revokePermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);
    ['svDate' => $svDate, 'stDate' => $stDate, 'rangeEnd' => $rangeEnd] = seedSvAndStAvailability();

    $response = $this->actingAs($user)
        ->getJson("/clinic/availabilities?start={$svDate}&end={$rangeEnd}&branch=ST")
        ->assertOk();

    $byDate = collect($response->json())->keyBy('date');

    // Unscoped (global) view sees both branches' open days, not just ST.
    expect($byDate[$svDate]['is_open'])->toBeTrue();
    expect($byDate[$stDate]['is_open'])->toBeTrue();
});

it('lets a global-access staff member with the permission scope read endpoints to a branch', function () {
    $user = globalStaffUser(Role::DIRECTOR);
    ['svDate' => $svDate, 'stDate' => $stDate, 'rangeEnd' => $rangeEnd] = seedSvAndStAvailability();

    $response = $this->actingAs($user)
        ->getJson("/clinic/availabilities?start={$svDate}&end={$rangeEnd}&branch=ST")
        ->assertOk();

    $byDate = collect($response->json())->keyBy('date');

    expect($byDate[$svDate]['is_open'])->toBeFalse();
    expect($byDate[$stDate]['is_open'])->toBeTrue();
});

it('lets a branch-scoped staff member with the permission read another branch through the read endpoints', function () {
    $user = branchScopedStaffUser('SV');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);
    ['svDate' => $svDate, 'stDate' => $stDate, 'rangeEnd' => $rangeEnd] = seedSvAndStAvailability();

    $response = $this->actingAs($user)
        ->getJson("/clinic/availabilities?start={$svDate}&end={$rangeEnd}&branch=ST")
        ->assertOk();

    $byDate = collect($response->json())->keyBy('date');

    expect($byDate[$svDate]['is_open'])->toBeFalse();
    expect($byDate[$stDate]['is_open'])->toBeTrue();
});

it('still enforces the base clinic_master_schedule permission on the master schedule route', function () {
    // Physician role has neither CLINIC_MASTER_SCHEDULE nor the branch filter permission.
    $user = staffUser(Role::PHYSICIAN);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule'))
        ->assertForbidden();
});

/**
 * Branch assignment (Staff Management) stores the full clinic name, e.g.
 * "CS Clinic" — see the clinics migration and StaffManagementController's
 * Rule::in(Clinic::pluck('name')). availableBranches must speak the same
 * vocabulary or a branch-scoped staff member's own branch never appears
 * among the selectable/highlighted options.
 */
it('defaults a CS-scoped staff member to their own clinic name, not a short code', function () {
    $user = branchScopedStaffUser('CS Clinic');

    $this->actingAs($user)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', false)
            ->where('clinicBranch', 'CS Clinic')
            ->where('availableBranches', ['CS Clinic', 'ST Clinic', 'SV Clinic'])
        );
});

it('includes a permitted branch-scoped staff members own clinic name among the toggle options', function () {
    $user = branchScopedStaffUser('CS Clinic');
    grantPermission($user, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

    $this->actingAs($user)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', true)
            ->where('clinicBranch', 'CS Clinic')
            ->where('availableBranches', ['CS Clinic', 'ST Clinic', 'SV Clinic'])
        );
});

it('keeps a CS-scoped staff member locked to CS Clinic even when ST Clinic is requested without the permission', function () {
    $user = branchScopedStaffUser('CS Clinic');

    $this->actingAs($user)
        ->get(route('clinic.master.schedule', ['branch' => 'ST Clinic']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canToggleBranch', false)
            ->where('clinicBranch', 'CS Clinic')
        );

    $this->actingAs($user)
        ->getJson('/clinic/schedule/snapshot?branch=ST Clinic')
        ->assertOk();

    // The write endpoint is the simplest way to prove the API layer also
    // resolves to the staff member's own clinic name: naming another branch is
    // refused, and an unnamed write lands on CS Clinic.
    $this->actingAs($user)->postJson('/clinic/availabilities?branch=ST Clinic', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertForbidden();

    $this->actingAs($user)->postJson('/clinic/availabilities', [
        'date' => now()->addDay()->toDateString(),
        'is_open' => true,
        'slots' => ['09:00'],
    ])->assertOk();

    expect(ClinicAvailability::query()->where('clinic_branch', 'ST Clinic')->exists())->toBeFalse();
    expect(ClinicAvailability::query()->where('clinic_branch', 'CS Clinic')->exists())->toBeTrue();
});

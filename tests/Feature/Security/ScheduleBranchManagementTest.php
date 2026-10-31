<?php

use App\Models\AuditLog;
use App\Models\ClinicAvailability;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

const CROSS_BRANCH = Permission::CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT;

function scheduleStaff(string $role, ?string $branch, bool $crossBranch = false): User
{
    $user = staffUser($role);
    $staff = ClinicStaff::where('user_id', $user->id)->first();
    $staff->update(['clinic_branch' => $branch]);

    if ($crossBranch) {
        ClinicStaffPermission::create([
            'clinic_staff_id' => $staff->id,
            'permission_key' => CROSS_BRANCH,
            'granted' => true,
        ]);
    }

    return $user->fresh();
}

function schedulePatient(int $number): Student
{
    return Student::query()->firstOrCreate(['student_number' => $number], [
        'first_name' => 'Schedule',
        'last_name' => 'Patient',
        'password' => Hash::make('password'),
        'must_change_password' => false,
        'birthdate' => '2000-01-01',
    ]);
}

function scheduleAppointment(?string $branch, string $status = 'pending', array $attributes = []): StudentAppointment
{
    static $number = 202611000;
    $number++;

    return StudentAppointment::query()->create(array_merge([
        'student_number' => schedulePatient($number)->student_number,
        'full_name' => 'Schedule Patient',
        'scheduled_at' => now()->addDays(3)->setTime(9, 0)->addMinutes($number % 1000),
        'reason' => 'Check-up',
        'appointment_type' => 'General',
        'clinic_branch' => $branch,
        'status' => $status,
    ], $attributes));
}

/**
 * Open slots on a date for a branch (null = the all-branches row). The raw
 * date rewrite is the same SQLite accommodation SlotClosureCancellationTest
 * makes: SQLite stores the cast date with a time, and the controller looks
 * rows up by "Y-m-d".
 */
function openBranchSlots(string $date, ?string $branch, array $slots = ['09:00', '11:00']): ClinicAvailability
{
    $availability = ClinicAvailability::query()->create([
        'date' => $date,
        'is_open' => true,
        'clinic_branch' => $branch,
        'slots' => array_fill_keys($slots, true),
    ]);

    DB::table('clinic_availabilities')->where('id', $availability->id)->update(['date' => $date]);

    return $availability;
}

/** Book a pending appointment at 09:00 on $date in $branch. */
function bookNineAm(string $date, ?string $branch): StudentAppointment
{
    return scheduleAppointment($branch, 'pending', ['scheduled_at' => $date.' 09:00:00']);
}

/** Close 09:00 on $date (keep 11:00), optionally naming a branch. */
function closeNineAm($test, User $user, string $date, array $branchInput = [])
{
    return $test->actingAs($user)->postJson(route('clinic.availabilities.bulk'), [
        'updates' => [['date' => $date, 'is_open' => true, 'slots' => ['11:00']]],
        ...$branchInput,
    ]);
}

function scheduleEndpoint($test, User $user, string $endpoint, StudentAppointment $appointment)
{
    $payload = match ($endpoint) {
        'status' => ['status' => 'completed'],
        'reject' => ['remark' => 'No slot'],
        'reschedule' => ['proposed_scheduled_at' => openSlotAt(now()->addDays(6)->setTime(13, 0))->toDateTimeString()],
        default => [],
    };

    return $test->actingAs($user)->patchJson(route("clinic.appointments.{$endpoint}", $appointment), $payload);
}

// --- Permission registration ------------------------------------------------

it('registers the cross-branch permission with a label and no role default', function () {
    expect(Permission::ALL)->toContain(CROSS_BRANCH);
    expect(Permission::LABELS[CROSS_BRANCH])->toBe('Master Schedule — Cross-Branch Management');

    foreach (Role::ALL as $role) {
        expect(app(PermissionResolver::class)->resolveFor($role, []))->not->toContain(CROSS_BRANCH);
    }
});

it('lets staff management grant and revoke the permission, with an audit row', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    $nurse = scheduleStaff(Role::NURSE, 'SV Clinic');
    $staff = $nurse->clinicStaff;
    $resolver = app(PermissionResolver::class);

    $this->actingAs($admin)
        ->patch(route('staff.management.permissions.update', $staff), ['overrides' => [CROSS_BRANCH => 'grant']])
        ->assertRedirect(route('staff.management.index'));

    expect($resolver->has($staff->fresh(), CROSS_BRANCH))->toBeTrue();
    expect(AuditLog::where('action', AuditLog::STAFF_PERMISSIONS_CHANGED)->latest('id')->first()->changes['granted'])
        ->toBe([CROSS_BRANCH]);

    $this->actingAs($admin)
        ->patch(route('staff.management.permissions.update', $staff), ['overrides' => [CROSS_BRANCH => 'default']])
        ->assertRedirect(route('staff.management.index'));

    expect($resolver->has($staff->fresh(), CROSS_BRANCH))->toBeFalse();
    expect(AuditLog::where('action', AuditLog::STAFF_PERMISSIONS_CHANGED)->latest('id')->first()->changes['revoked'])
        ->toBe([CROSS_BRANCH]);
});

// --- Appointments -----------------------------------------------------------

it('lets a branch-scoped holder manage a specific other branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = scheduleAppointment('ST Clinic', $status);

    scheduleEndpoint($this, scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true), $endpoint, $appointment)
        ->assertOk();
})->with(['status', 'approve', 'reject', 'reschedule']);

it('still stops a branch-scoped non-holder managing another branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = scheduleAppointment('ST Clinic', $status);

    scheduleEndpoint($this, scheduleStaff(Role::DIRECTOR, 'SV Clinic'), $endpoint, $appointment)
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe($status);
})->with(['status', 'approve', 'reject', 'reschedule']);

it('keeps unassigned appointments with global staff, even for a holder', function () {
    $appointment = scheduleAppointment(null);

    scheduleEndpoint($this, scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true), 'approve', $appointment)
        ->assertForbidden();
    scheduleEndpoint($this, scheduleStaff(Role::NURSE, null), 'approve', $appointment)
        ->assertOk();
});

it('lets global staff manage any branch without the permission', function () {
    $appointment = scheduleAppointment('ST Clinic');

    scheduleEndpoint($this, scheduleStaff(Role::NURSE, null), 'approve', $appointment)->assertOk();
});

it('does not let the permission lift specialty limits', function () {
    $medical = scheduleAppointment('ST Clinic', 'approved', ['appointment_type' => 'General']);
    $dental = scheduleAppointment('ST Clinic', 'approved', ['appointment_type' => 'Cleaning']);
    $dentist = scheduleStaff(Role::DENTIST, 'SV Clinic', crossBranch: true);

    scheduleEndpoint($this, $dentist, 'status', $medical)->assertForbidden();
    scheduleEndpoint($this, $dentist, 'status', $dental)->assertOk();
    scheduleEndpoint($this, $dentist, 'approve', scheduleAppointment('ST Clinic'))->assertForbidden();
});

it('does not let the permission reopen a missed appointment', function () {
    $appointment = scheduleAppointment('ST Clinic', 'missed');

    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => 'approved'])
        ->assertStatus(409);

    expect($appointment->fresh()->status)->toBe('missed');
});

// --- Single-day availability ------------------------------------------------

it('stops a non-holder saving another branch\'s availability', function () {
    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic'))
        ->postJson(route('clinic.availabilities.store').'?branch=ST+Clinic', [
            'date' => now()->addDays(4)->toDateString(), 'is_open' => true, 'slots' => ['09:00'],
        ])
        ->assertForbidden();

    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic'))
        ->postJson(route('clinic.availabilities.store'), [
            'date' => now()->addDays(4)->toDateString(), 'is_open' => true, 'slots' => ['09:00'], 'clinic_branch' => 'ST Clinic',
        ])
        ->assertForbidden();

    expect(ClinicAvailability::where('clinic_branch', 'ST Clinic')->exists())->toBeFalse();
});

it('saves a branch-scoped staff member\'s availability to their own branch by default', function (array $branchInput) {
    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true))
        ->postJson(route('clinic.availabilities.store'), [
            'date' => now()->addDays(4)->toDateString(), 'is_open' => true, 'slots' => ['09:00'], ...$branchInput,
        ])
        ->assertOk();

    expect(ClinicAvailability::pluck('clinic_branch')->all())->toBe(['SV Clinic']);
})->with([
    'no branch' => [[]],
    'empty branch' => [['clinic_branch' => '']],
    'null branch' => [['clinic_branch' => null]],
]);

it('lets a holder save a specific other branch\'s availability', function () {
    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true))
        ->postJson(route('clinic.availabilities.store'), [
            'date' => now()->addDays(4)->toDateString(), 'is_open' => true, 'slots' => ['09:00'], 'clinic_branch' => 'ST Clinic',
        ])
        ->assertOk();

    expect(ClinicAvailability::pluck('clinic_branch')->all())->toBe(['ST Clinic']);
});

it('refuses a holder naming a branch that does not exist', function () {
    $this->actingAs(scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true))
        ->postJson(route('clinic.availabilities.store'), [
            'date' => now()->addDays(4)->toDateString(), 'is_open' => true, 'slots' => ['09:00'], 'clinic_branch' => 'Nowhere Clinic',
        ])
        ->assertStatus(422);

    expect(ClinicAvailability::exists())->toBeFalse();
});

// --- Bulk availability (slot closure rejects bookings) ----------------------

it('stops a non-holder closing another branch\'s slots', function () {
    Queue::fake();
    $date = now()->addDays(5)->toDateString();
    openBranchSlots($date, 'ST Clinic');
    $booking = bookNineAm($date, 'ST Clinic');

    closeNineAm($this, scheduleStaff(Role::DIRECTOR, 'SV Clinic'), $date, ['clinic_branch' => 'ST Clinic'])
        ->assertForbidden();

    expect($booking->fresh()->status)->toBe('pending');
    expect(ClinicAvailability::where('clinic_branch', 'ST Clinic')->first()->slots)->toHaveKey('09:00');
});

it('lets a holder close a specific other branch\'s slots', function () {
    Queue::fake();
    $date = now()->addDays(5)->toDateString();
    openBranchSlots($date, 'ST Clinic');
    $booking = bookNineAm($date, 'ST Clinic');

    closeNineAm($this, scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true), $date, ['clinic_branch' => 'ST Clinic'])
        ->assertOk();

    expect($booking->fresh()->status)->toBe('rejected');
});

it('never turns a holder\'s missing or empty branch into an all-branches closure', function (array $branchInput) {
    Queue::fake();
    $date = now()->addDays(5)->toDateString();
    openBranchSlots($date, null);
    $booking = bookNineAm($date, 'ST Clinic');

    closeNineAm($this, scheduleStaff(Role::NURSE, 'SV Clinic', crossBranch: true), $date, $branchInput)
        ->assertOk();

    // The write lands on the holder's own branch; the all-branches row and
    // the other branch's booking are untouched.
    expect($booking->fresh()->status)->toBe('pending');
    expect(ClinicAvailability::whereNull('clinic_branch')->first()->slots)->toHaveKey('09:00');
    expect(ClinicAvailability::where('clinic_branch', 'SV Clinic')->exists())->toBeTrue();
})->with([
    'no branch' => [[]],
    'empty branch' => [['clinic_branch' => '']],
    'null branch' => [['clinic_branch' => null]],
]);

it('still lets global staff close a slot across all branches', function () {
    Queue::fake();
    $date = now()->addDays(5)->toDateString();
    openBranchSlots($date, null);
    $booking = bookNineAm($date, 'ST Clinic');

    // An all-branches write may only close (opening needs a satellite), so
    // close the whole day.
    $this->actingAs(scheduleStaff(Role::DIRECTOR, null))
        ->postJson(route('clinic.availabilities.bulk'), [
            'updates' => [['date' => $date, 'is_open' => false, 'slots' => []]],
        ])
        ->assertOk();

    expect($booking->fresh()->status)->toBe('rejected');
});

// --- Deleting availability --------------------------------------------------

it('checks the availability row\'s branch before deleting it', function (string $role, ?string $staffBranch, bool $crossBranch, ?string $rowBranch, bool $allowed) {
    $row = openBranchSlots(now()->addDays(7)->toDateString(), $rowBranch);

    $response = $this->actingAs(scheduleStaff($role, $staffBranch, $crossBranch))
        ->deleteJson(route('clinic.availabilities.destroy', $row));

    if ($allowed) {
        $response->assertOk();
        expect(ClinicAvailability::find($row->id))->toBeNull();
    } else {
        $response->assertForbidden();
        expect(ClinicAvailability::find($row->id))->not->toBeNull();
    }
})->with([
    'non-holder, other branch' => [Role::DIRECTOR, 'SV Clinic', false, 'ST Clinic', false],
    'non-holder, own branch' => [Role::NURSE, 'SV Clinic', false, 'SV Clinic', true],
    'holder, other branch' => [Role::NURSE, 'SV Clinic', true, 'ST Clinic', true],
    'holder, all-branches row' => [Role::NURSE, 'SV Clinic', true, null, false],
    'global, all-branches row' => [Role::DIRECTOR, null, false, null, true],
]);

// --- Master Schedule props --------------------------------------------------

it('keeps branch-filter viewing and reports whether the branch in view is manageable', function (?string $staffBranch, bool $crossBranch, string $viewing, bool $canManage) {
    $this->actingAs(scheduleStaff(Role::DIRECTOR, $staffBranch, $crossBranch))
        ->get(route('clinic.master.schedule', ['branch' => $viewing]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('clinicBranch', $viewing)
            ->where('canToggleBranch', true)
            ->where('canManageBranch', $canManage)
            ->where('staffBranch', $staffBranch)
            ->where('canManageOtherBranches', $crossBranch));
})->with([
    'branch director, other branch' => ['SV Clinic', false, 'ST Clinic', false],
    'branch director, own branch' => ['SV Clinic', false, 'SV Clinic', true],
    'holder, other branch' => ['SV Clinic', true, 'ST Clinic', true],
    'global director, any branch' => [null, false, 'ST Clinic', true],
]);

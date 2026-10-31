<?php

use App\Models\AuditLog;
use App\Models\ClinicStaff;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;

function authzStudent(int $number = 202609001): Student
{
    return Student::query()->firstOrCreate(['student_number' => $number], [
        'first_name' => 'Authz',
        'last_name' => 'Student',
        'password' => Hash::make('password'),
        'must_change_password' => false,
        'birthdate' => '2000-01-01',
    ]);
}

function authzEmployee(int $number = 2026009001): Employee
{
    return Employee::query()->firstOrCreate(['employee_number' => $number], [
        'first_name' => 'Authz',
        'last_name' => 'Employee',
        'email' => "authz.{$number}@example.com",
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

function authzAppointment(array $attributes = []): StudentAppointment
{
    if (! array_key_exists('employee_number', $attributes)) {
        $attributes['student_number'] ??= authzStudent()->student_number;
    }

    return StudentAppointment::query()->create(array_merge([
        'full_name' => 'Authz Patient',
        'scheduled_at' => now()->addDays(3)->setTime(9, 0),
        'reason' => 'Check-up',
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'status' => 'approved',
    ], $attributes));
}

function branchStaff(string $role, ?string $branch): User
{
    $user = staffUser($role);
    ClinicStaff::where('user_id', $user->id)->update(['clinic_branch' => $branch]);

    return $user->fresh();
}

function staffEndpointRequest($test, User $user, string $endpoint, StudentAppointment $appointment)
{
    $payload = match ($endpoint) {
        'status' => ['status' => 'completed'],
        'reject' => ['remark' => 'No slot'],
        'reschedule' => ['proposed_scheduled_at' => openSlotAt(now()->addDays(5)->setTime(10, 0))->toDateTimeString()],
        default => [],
    };

    return $test->actingAs($user)->patchJson(route("clinic.appointments.{$endpoint}", $appointment), $payload);
}

// --- V1: status transitions -------------------------------------------------

it('allows the provider status moves the workflow needs', function (string $from, string $to) {
    $appointment = authzAppointment(['status' => $from]);

    $this->actingAs(staffUser(Role::NURSE))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => $to])
        ->assertOk()
        ->assertJson(['ok' => true, 'status' => $to]);

    expect($appointment->fresh()->status)->toBe($to);
})->with([
    ['approved', 'completed'],
    ['approved', 'missed'],
]);

it('rejects status moves outside the workflow and leaves the status alone', function (string $from, string $to) {
    $appointment = authzAppointment(['status' => $from]);

    $this->actingAs(staffUser(Role::NURSE))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => $to])
        ->assertStatus(409);

    expect($appointment->fresh()->status)->toBe($from);
    expect(AuditLog::where('subject_id', (string) $appointment->id)->exists())->toBeFalse();
})->with([
    ['cancelled', 'approved'],
    ['rejected', 'approved'],
    ['rescheduled', 'approved'],
    ['pending', 'completed'],
    ['pending', 'missed'],
    ['completed', 'approved'],
    ['completed', 'missed'],
    ['missed', 'approved'],
    ['missed', 'completed'],
]);

// A second booking in the released slot can't be seeded here: on SQLite the
// partial unique index on scheduled_at ends up as a plain unique index. So
// check the slot itself stays free for the next patient.
it('does not let a cancelled appointment reclaim its released slot', function () {
    $when = now()->addDays(4)->setTime(11, 0);
    $cancelled = authzAppointment(['status' => 'cancelled', 'scheduled_at' => $when]);

    $this->actingAs(staffUser(Role::NURSE))
        ->patchJson(route('clinic.appointments.status', $cancelled), ['status' => 'approved'])
        ->assertStatus(409);

    expect($cancelled->fresh()->status)->toBe('cancelled');
    expect(StudentAppointment::slotIsTaken($when, 'SV Clinic'))->toBeFalse();
});

// --- V2: branch and specialty scoping ---------------------------------------

it('stops branch-locked staff acting on another branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment(['status' => $status, 'clinic_branch' => 'ST Clinic']);

    staffEndpointRequest($this, branchStaff(Role::NURSE, 'SV Clinic'), $endpoint, $appointment)
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe($status);
})->with(['status', 'approve', 'reject', 'reschedule']);

it('lets branch-locked staff act on their own branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment(['status' => $status, 'clinic_branch' => 'SV Clinic']);

    staffEndpointRequest($this, branchStaff(Role::NURSE, 'SV Clinic'), $endpoint, $appointment)
        ->assertOk();
})->with(['status', 'approve', 'reject', 'reschedule']);

it('stops a branch director with the branch filter changing another branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment(['status' => $status, 'clinic_branch' => 'ST Clinic']);

    staffEndpointRequest($this, branchStaff(Role::DIRECTOR, 'SV Clinic'), $endpoint, $appointment)
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe($status);
})->with(['status', 'approve', 'reject', 'reschedule']);

it('lets a branch director change their own branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment(['status' => $status, 'clinic_branch' => 'SV Clinic']);

    staffEndpointRequest($this, branchStaff(Role::DIRECTOR, 'SV Clinic'), $endpoint, $appointment)
        ->assertOk();
})->with(['status', 'approve', 'reject', 'reschedule']);

it('lets global staff change any branch', function (string $endpoint) {
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment(['status' => $status, 'clinic_branch' => 'ST Clinic']);

    staffEndpointRequest($this, branchStaff(Role::DIRECTOR, null), $endpoint, $appointment)
        ->assertOk();
})->with(['status', 'approve', 'reject', 'reschedule']);

it('still lets a branch director with the branch filter view another branch', function () {
    $this->actingAs(branchStaff(Role::DIRECTOR, 'SV Clinic'))
        ->get(route('clinic.master.schedule', ['branch' => 'ST Clinic']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('clinicBranch', 'ST Clinic')
            ->where('canToggleBranch', true));
});

it('applies branch scoping to employee appointments too', function () {
    $appointment = authzAppointment([
        'employee_number' => authzEmployee()->employee_number,
        'status' => 'pending',
        'clinic_branch' => 'ST Clinic',
    ]);

    staffEndpointRequest($this, branchStaff(Role::NURSE, 'SV Clinic'), 'approve', $appointment)
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('pending');
});

it('stops a dentist marking a medical appointment', function (string $to) {
    $appointment = authzAppointment(['appointment_type' => 'General']);

    $this->actingAs(staffUser(Role::DENTIST))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => $to])
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('approved');
})->with(['completed', 'missed']);

it('stops a physician marking a dental appointment', function () {
    $appointment = authzAppointment(['appointment_type' => 'Cleaning']);

    $this->actingAs(staffUser(Role::PHYSICIAN))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => 'completed'])
        ->assertForbidden();
});

it('lets providers mark appointments of their own specialty', function (string $role, string $type) {
    $appointment = authzAppointment(['appointment_type' => $type]);

    $this->actingAs(staffUser($role))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => 'completed'])
        ->assertOk();
})->with([
    [Role::DENTIST, 'Cleaning'],
    [Role::DENTIST, 'Pasta'],
    [Role::PHYSICIAN, 'General'],
]);

it('lets master-schedule staff mark any appointment type', function (string $type) {
    $appointment = authzAppointment(['appointment_type' => $type]);

    $this->actingAs(staffUser(Role::NURSE))
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => 'missed'])
        ->assertOk();
})->with(['General', 'Cleaning']);

it('keeps providers off the master-schedule actions', function (string $endpoint) {
    $appointment = authzAppointment(['status' => 'pending']);

    staffEndpointRequest($this, staffUser(Role::PHYSICIAN), $endpoint, $appointment)
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('pending');
})->with(['approve', 'reject', 'reschedule']);

it('refuses a web user without a staff record', function () {
    $appointment = authzAppointment();

    $this->actingAs(User::factory()->create())
        ->patchJson(route('clinic.appointments.status', $appointment), ['status' => 'completed'])
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('approved');
});

it('keeps patients off the staff appointment endpoints', function (string $guard, string $endpoint) {
    $patient = $guard === 'student' ? authzStudent() : authzEmployee();
    $status = $endpoint === 'status' ? 'approved' : 'pending';
    $appointment = authzAppointment($guard === 'student'
        ? ['status' => $status]
        : ['status' => $status, 'employee_number' => $patient->employee_number]);

    $response = $this->actingAs($patient, $guard)
        ->patchJson(route("clinic.appointments.{$endpoint}", $appointment), ['status' => 'completed', 'remark' => 'x']);

    expect($response->status())->toBeIn([401, 403]);
    expect($appointment->fresh()->status)->toBe($status);
})->with(['student', 'employee'])->with(['status', 'approve', 'reject', 'reschedule']);

// --- V3: patient cancellation states ----------------------------------------

it('lets a student cancel an approved or rescheduled appointment', function (string $from) {
    $appointment = authzAppointment(['status' => $from]);

    $this->actingAs(authzStudent(), 'student')
        ->patch(route('student.appointments.cancel', $appointment))
        ->assertRedirect(route('student.appointments.index', absolute: false));

    expect($appointment->fresh()->status)->toBe('cancelled');
})->with(['approved', 'rescheduled']);

it('lets a student cancel a pending appointment', function () {
    $appointment = authzAppointment(['status' => 'pending']);

    $this->actingAs(authzStudent(), 'student')
        ->patch(route('student.appointments.cancel', $appointment))
        ->assertRedirect(route('student.appointments.index', absolute: false));

    expect(StudentAppointment::find($appointment->id))->toBeNull();
});

it('refuses to cancel an appointment that is already settled', function (string $from) {
    $appointment = authzAppointment(['status' => $from]);

    $this->actingAs(authzStudent(), 'student')
        ->patch(route('student.appointments.cancel', $appointment))
        ->assertRedirect(route('student.appointments.index', absolute: false))
        ->assertSessionHas('status', 'This appointment can no longer be cancelled.');

    expect($appointment->fresh()->status)->toBe($from);
    expect(AuditLog::where('action', AuditLog::APPOINTMENT_CANCELLED)->exists())->toBeFalse();
})->with(['completed', 'missed', 'rejected', 'cancelled']);

it('refuses an employee cancelling an appointment that is already settled', function (string $from) {
    $employee = authzEmployee();
    $appointment = authzAppointment(['employee_number' => $employee->employee_number, 'status' => $from]);

    $this->actingAs($employee, 'employee')
        ->patch(route('employee.appointments.cancel', $appointment))
        ->assertRedirect(route('employee.appointments.index', absolute: false))
        ->assertSessionHas('status', 'This appointment can no longer be cancelled.');

    expect($appointment->fresh()->status)->toBe($from);
    expect(AuditLog::where('action', AuditLog::APPOINTMENT_CANCELLED)->exists())->toBeFalse();
})->with(['completed', 'missed', 'rejected', 'cancelled']);

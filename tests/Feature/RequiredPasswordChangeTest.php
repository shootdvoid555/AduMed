<?php

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Support\Facades\Hash;

function flaggedStudent(bool $mustChange = true): Student
{
    return Student::query()->create([
        'student_number' => 202699001,
        'first_name' => 'Flag',
        'last_name' => 'Student',
        'email' => 'flag@example.com',
        'phone' => '09171234567',
        'password' => Hash::make('initial-pass'),
        'birthdate' => '2000-01-01',
        'must_change_password' => $mustChange,
    ]);
}

function validProfileSubmission(array $overrides = []): array
{
    return array_merge([
        'current_password' => 'initial-pass',
        'first_name' => 'Flag',
        'last_name' => 'Student',
        'birthdate' => '2000-01-01',
        'email' => 'flag@example.com',
        'phone' => '09171234567',
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
        'verified' => true,
    ], $overrides);
}

it('redirects a flagged patient with a birthdate to profile completion', function () {
    $this->actingAs(flaggedStudent(), 'student')
        ->get('/student/account')
        ->assertRedirect(route('student.profile.complete'));
});

it('does not redirect an unflagged patient', function () {
    $this->actingAs(flaggedStudent(false), 'student')
        ->get('/student/account')
        ->assertOk();
});

it('clears the flag once the profile is completed', function () {
    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission())
        
        ->assertRedirect(route('student.home'));

    expect($student->fresh()->must_change_password)->toBeFalse();
});

it('flags employees too', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026990001,
        'first_name' => 'Flag',
        'last_name' => 'Employee',
        'email' => 'flagemp@example.com',
        'phone' => '09171234568',
        'password' => Hash::make('initial-pass'),
        'birthdate' => '1990-01-01',
        'must_change_password' => true,
    ]);

    $this->actingAs($employee, 'employee')
        ->get('/employee/account')
        ->assertRedirect(route('employee.profile.complete'));
});

it('shows a quick-registered patient the fields staff left blank, prefilled where known', function () {
    $student = Student::query()->create([
        'student_number' => 202699002,
        'first_name' => 'Walk',
        'last_name' => 'In',
        'password' => Hash::make('initial-pass'),
        'must_change_password' => true,
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/profile/complete')
        ->assertInertia(fn ($page) => $page
            ->component('Auth/CompleteProfile')
            ->where('profile.first_name', 'Walk')
            ->where('profile.email', null)
            ->where('profile.birthdate', null)
            ->where('idNumber', '202699002'));
});

it('cannot skip the required fields or the confirmation', function (string $field) {
    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission([$field => null]))
        ->assertSessionHasErrors($field);

    expect($student->fresh()->must_change_password)->toBeTrue();
})->with(['first_name', 'last_name', 'birthdate', 'email', 'phone', 'password', 'verified']);

it('lets a patient correct details staff entered wrongly', function () {
    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission([
            'first_name' => 'Fixed',
            'middle_initial' => 'Q',
            'email' => 'Fixed@Example.com',
            'birthdate' => '2001-02-03',
        ]))
        ->assertRedirect(route('student.home'));

    $student->refresh();

    expect($student->first_name)->toBe('Fixed')
        ->and($student->middle_initial)->toBe('Q')
        ->and($student->email)->toBe('fixed@example.com')
        ->and($student->birthdate->toDateString())->toBe('2001-02-03')
        ->and($student->must_change_password)->toBeFalse();
});

it('rejects an email another patient already uses, but not the patient\'s own', function () {
    Employee::query()->create([
        'employee_number' => 2026990002,
        'first_name' => 'Other',
        'last_name' => 'Person',
        'email' => 'taken@example.com',
        'password' => Hash::make('x'),
    ]);

    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['email' => 'taken@example.com']))
        ->assertSessionHasErrors('email');

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission())
        ->assertSessionHasNoErrors();
});

it('rejects a malformed phone and a wrong current password', function () {
    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['phone' => '12345']))
        ->assertSessionHasErrors('phone');

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['current_password' => 'nope']))
        ->assertSessionHasErrors('current_password');

    expect($student->fresh()->must_change_password)->toBeTrue();
});

it('completes the same setup for an employee', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026990003,
        'first_name' => 'Emp',
        'last_name' => 'Loyee',
        'password' => Hash::make('initial-pass'),
        'must_change_password' => true,
    ]);

    $this->actingAs($employee, 'employee')
        ->post('/employee/profile/complete', validProfileSubmission([
            'first_name' => 'Emp',
            'last_name' => 'Loyee',
            'email' => 'emp@example.com',
        ]))
        ->assertRedirect(route('employee.home'));

    expect($employee->fresh()->must_change_password)->toBeFalse()
        ->and($employee->fresh()->email)->toBe('emp@example.com');
});

it('shows a student their current athlete and student-assistant details for review', function () {
    $student = flaggedStudent();
    $student->update(['is_athlete' => true, 'sport' => 'Basketball']);

    $this->actingAs($student, 'student')
        ->get('/student/profile/complete')
        ->assertInertia(fn ($page) => $page
            ->where('isStudent', true)
            ->where('profile.is_athlete', true)
            ->where('profile.sport', 'Basketball')
            ->where('profile.is_student_assistant', false));
});

it('stores athlete and student-assistant details from first login', function () {
    $student = flaggedStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission([
            'is_athlete' => true,
            'sport' => 'Volleyball',
            'is_student_assistant' => true,
            'student_assistant_department' => 'Library',
        ]))
        ->assertRedirect(route('student.home'));

    $student->refresh();

    expect($student->is_athlete)->toBeTrue()
        ->and($student->sport)->toBe('Volleyball')
        ->and($student->is_student_assistant)->toBeTrue()
        ->and($student->student_assistant_department)->toBe('Library');
});

it('requires the sport and department only while their flag is ticked, and drops stale details', function () {
    $student = flaggedStudent();
    $student->update(['is_athlete' => true, 'sport' => 'Chess']);

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['is_athlete' => true, 'sport' => '']))
        ->assertSessionHasErrors('sport');

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission([
            'is_student_assistant' => true,
            'student_assistant_department' => '',
        ]))
        ->assertSessionHasErrors('student_assistant_department');

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['is_athlete' => false, 'sport' => 'Chess']))
        ->assertRedirect(route('student.home'));

    expect($student->fresh()->is_athlete)->toBeFalse()
        ->and($student->fresh()->sport)->toBeNull();
});

it('does not offer the student-only fields to an employee', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026990004,
        'first_name' => 'No',
        'last_name' => 'Sport',
        'password' => Hash::make('initial-pass'),
        'must_change_password' => true,
    ]);

    $this->actingAs($employee, 'employee')
        ->get('/employee/profile/complete')
        ->assertInertia(fn ($page) => $page->where('isStudent', false)->missing('profile.is_athlete'));

    $this->actingAs($employee, 'employee')
        ->post('/employee/profile/complete', validProfileSubmission([
            'first_name' => 'No',
            'last_name' => 'Sport',
            'email' => 'nosport@example.com',
            'is_athlete' => true,
            'sport' => 'Golf',
        ]))
        ->assertRedirect(route('employee.home'));
});

function flaggedEmployee(?string $department = 'Registrar'): Employee
{
    return Employee::query()->create([
        'employee_number' => 2026990005,
        'first_name' => 'Dept',
        'last_name' => 'Employee',
        'department_id' => $department ? departmentId($department) : null,
        'password' => Hash::make('initial-pass'),
        'must_change_password' => true,
    ]);
}

it('shows an employee their registered department for review, and students no department', function () {
    $this->actingAs(flaggedEmployee(), 'employee')
        ->get('/employee/profile/complete')
        ->assertInertia(fn ($page) => $page
            ->where('isStudent', false)
            ->where('profile.department_id', departmentId('Registrar'))
            ->has('departments'));

    $this->actingAs(flaggedStudent(), 'student')
        ->get('/student/profile/complete')
        ->assertInertia(fn ($page) => $page->missing('profile.department_id')->where('departments', []));
});

it('lets an employee correct or supply their department at first login', function () {
    $employee = flaggedEmployee(null);

    $this->actingAs($employee, 'employee')
        ->post('/employee/profile/complete', validProfileSubmission([
            'first_name' => 'Dept',
            'last_name' => 'Employee',
            'email' => 'dept@example.com',
            'department_id' => departmentId('Human Resources'),
        ]))
        ->assertRedirect(route('employee.home'));

    expect($employee->fresh()->department->name)->toBe('Human Resources');
});

it('keeps the employee department optional but limited to known departments, as in registration', function () {
    $employee = flaggedEmployee();

    $this->actingAs($employee, 'employee')
        ->post('/employee/profile/complete', validProfileSubmission([
            'first_name' => 'Dept',
            'last_name' => 'Employee',
            'email' => 'dept@example.com',
            'department_id' => 999999,
        ]))
        ->assertSessionHasErrors('department_id');

    $this->actingAs($employee, 'employee')
        ->post('/employee/profile/complete', validProfileSubmission([
            'first_name' => 'Dept',
            'last_name' => 'Employee',
            'email' => 'dept@example.com',
            'department_id' => '',
        ]))
        ->assertRedirect(route('employee.home'));

    expect($employee->fresh()->department_id)->toBeNull();
});

it('does not let a student overwrite their department through first login', function () {
    $student = flaggedStudent();
    $student->update(['department' => 'Engineering']);

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', validProfileSubmission(['department' => 'Hacked']))
        ->assertRedirect(route('student.home'));

    expect($student->fresh()->department)->toBe('Engineering');
});

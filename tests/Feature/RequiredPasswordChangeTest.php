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
        ->post('/student/profile/complete', [
            'current_password' => 'initial-pass',
            'birthdate' => '2000-01-01',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
            'phone' => '09171234567',
        ])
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

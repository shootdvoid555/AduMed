<?php

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Support\Facades\Hash;

test('patient login screen can be rendered', function () {
    $response = $this->get('/patient/login');

    $response->assertOk();
});

test('student can authenticate using valid credentials', function () {
    $student = Student::query()->create([
        'student_number' => 202601001,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
    ]);

    $response = $this->post('/patient/login', [
        'id_number' => $student->student_number,
        'password' => 'student-password',
    ]);

    $this->assertAuthenticated('student');
    $response->assertRedirect(route('student.appointments.index', absolute: false));
});

test('employee can authenticate using valid credentials', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026010001,
        'first_name' => 'Test',
        'last_name' => 'Employee',
        'password' => Hash::make('employee-password'),
    ]);

    $response = $this->post('/patient/login', [
        'id_number' => $employee->employee_number,
        'password' => 'employee-password',
    ]);

    $this->assertAuthenticated('employee');
    $response->assertRedirect(route('employee.appointments.index', absolute: false));
});

test('student cannot authenticate with invalid credentials', function () {
    Student::query()->create([
        'student_number' => 202601002,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
    ]);

    $response = $this->from('/patient/login')->post('/patient/login', [
        'id_number' => 202601002,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest('student');
    $response->assertSessionHasErrors('id_number');
    $response->assertRedirect('/patient/login');
});

test('student can log out', function () {
    $student = Student::query()->create([
        'student_number' => 202601003,        'first_name' => 'Test',
        'last_name' => 'Student',        'password' => Hash::make('student-password'),
    ]);

    $response = $this->actingAs($student, 'student')->post('/patient/logout');

    $this->assertGuest('student');
    $response->assertRedirect('/patient/login');
});

test('scheduling scaffold route is protected for students', function () {
    $this->get('/student/appointments')
        ->assertRedirect('/patient/login');
});

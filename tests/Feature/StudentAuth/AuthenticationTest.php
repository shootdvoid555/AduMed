<?php

use App\Models\Student;
use Illuminate\Support\Facades\Hash;

test('student login screen can be rendered', function () {
    $response = $this->get('/student/login');

    $response->assertOk();
});

test('student can authenticate using valid credentials', function () {
    $student = Student::query()->create([
        'student_number' => '2026-1001',
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
    ]);

    $response = $this->post('/student/login', [
        'student_number' => $student->student_number,
        'password' => 'student-password',
    ]);

    $this->assertAuthenticated('student');
    $response->assertRedirect(route('student.appointments.index', absolute: false));
});

test('student cannot authenticate with invalid credentials', function () {
    Student::query()->create([
        'student_number' => '2026-1002',
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
    ]);

    $response = $this->from('/student/login')->post('/student/login', [
        'student_number' => '2026-1002',
        'password' => 'wrong-password',
    ]);

    $this->assertGuest('student');
    $response->assertSessionHasErrors('student_number');
    $response->assertRedirect('/student/login');
});

test('student can log out', function () {
    $student = Student::query()->create([
        'student_number' => '2026-1003',        'first_name' => 'Test',
        'last_name' => 'Student',        'password' => Hash::make('student-password'),
    ]);

    $response = $this->actingAs($student, 'student')->post('/student/logout');

    $this->assertGuest('student');
    $response->assertRedirect('/student/login');
});

test('scheduling scaffold route is protected for students', function () {
    $this->get('/student/appointments')
        ->assertRedirect('/student/login');
});

<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function badgeStudent(int $number = 202600950): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Badge',
        'last_name' => 'Student',
        'email' => "badge{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

/**
 * scheduled_at is unique — one appointment per clinic slot — so each call takes
 * its own hour rather than colliding on a shared default.
 */
function badgeAppointment(Student $student, string $status, int $hour = 9): StudentAppointment
{
    return StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDay()->setTime($hour, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => $status,
    ]);
}

it('shares the pending appointment count with staff pages', function () {
    $student = badgeStudent();
    badgeAppointment($student, 'pending', 9);
    badgeAppointment($student, 'pending', 10);
    badgeAppointment($student, 'approved', 11);

    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffPendingAppointments', 2)
        );
});

it('clears the count once nothing is awaiting a decision', function () {
    badgeAppointment(badgeStudent(), 'approved');

    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffPendingAppointments', 0)
        );
});

/**
 * Patients authenticate through their own guards, so the staff count() must
 * never run for them — and must never leak the clinic's queue depth.
 */
it('does not expose a pending count to patients', function () {
    $student = badgeStudent();
    badgeAppointment($student, 'pending');

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->where('staffPendingAppointments', 0)
        );
});

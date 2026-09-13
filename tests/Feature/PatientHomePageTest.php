<?php

use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function homeStudent(int $number = 202600900): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Home',
        'last_name' => 'Student',
        'email' => "home{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function homeEmployee(int $number = 2026009001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Home',
        'last_name' => 'Employee',
        'email' => "home{$number}@example.com",
        'phone' => '09171234568',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

function homeAppointment(Student $student, string $status, string $when, array $extra = []): StudentAppointment
{
    return StudentAppointment::query()->create(array_merge([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => $when,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => $status,
    ], $extra));
}

it('renders the home page for a student', function () {
    $student = homeStudent();

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Patient/Home')
            ->where('patientType', 'student')
            ->has('upcomingAppointments', 0)
            ->has('careNotes', 0));
});

it('renders the home page for an employee', function () {
    $employee = homeEmployee();

    $this->actingAs($employee, 'employee')
        ->get('/employee/home')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Patient/Home')
            ->where('patientType', 'employee'));
});

it('lists only future appointments the patient is still expected at', function () {
    $student = homeStudent();

    homeAppointment($student, 'approved', now()->subWeek()->setTime(9, 0)->toDateTimeString());
    homeAppointment($student, 'cancelled', now()->addWeek()->setTime(9, 0)->toDateTimeString());
    homeAppointment($student, 'rejected', now()->addWeeks(2)->setTime(9, 0)->toDateTimeString());
    $keep = homeAppointment($student, 'approved', now()->addDays(3)->setTime(11, 0)->toDateTimeString());

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingAppointments', 1)
            ->where('upcomingAppointments.0.id', $keep->id)
            ->where('nextAppointment.id', $keep->id));
});

it('surfaces dispensed medicine and follow-up instructions as care notes', function () {
    $student = homeStudent();

    DispensingRecord::query()->create([
        'student_number' => $student->student_number,
        'dispensed_by' => 'Nurse Reyes',
        'dispensed_items' => [
            ['id' => 1, 'name' => 'Paracetamol', 'quantity' => 10, 'unit' => 'tablet'],
        ],
        'notes' => 'One tablet every 6 hours after meals.',
    ]);

    homeAppointment($student, 'completed', now()->subDay()->setTime(9, 0)->toDateTimeString(), [
        'follow_up_plan' => ['Return in two weeks for a recheck.'],
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(function (Assert $page) {
            $page->has('careNotes', 2);

            $notes = collect($page->toArray()['props']['careNotes']);

            $medication = $notes->firstWhere('kind', 'medication');
            expect($medication['body'])->toBe('One tablet every 6 hours after meals.')
                ->and($medication['source'])->toBe('Nurse Reyes')
                ->and($medication['items'][0]['name'])->toBe('Paracetamol')
                ->and($medication['items'][0]['quantity'])->toBe(10);

            $followUp = $notes->firstWhere('kind', 'follow_up');
            expect($followUp['body'])->toBe('Return in two weeks for a recheck.');
        });
});

it('does not show one patient the care notes of another', function () {
    $mine = homeStudent();
    $theirs = homeStudent(202600901);

    DispensingRecord::query()->create([
        'student_number' => $theirs->student_number,
        'dispensed_by' => 'Nurse Reyes',
        'dispensed_items' => [['id' => 1, 'name' => 'Amoxicillin', 'quantity' => 21, 'unit' => 'capsule']],
        'notes' => 'Finish the full course.',
    ]);

    $this->actingAs($mine, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page->has('careNotes', 0));
});

it('keeps a student and an employee with the same number apart', function () {
    // student_number and employee_number are separate sequences, so a
    // dispensing record keyed on one must never match the other.
    $student = homeStudent(202600902);

    DispensingRecord::query()->create([
        'employee_number' => homeEmployee(2026009022)->employee_number,
        'dispensed_by' => 'Nurse Reyes',
        'dispensed_items' => [['id' => 1, 'name' => 'Ibuprofen', 'quantity' => 6, 'unit' => 'tablet']],
        'notes' => 'Take with food.',
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page->has('careNotes', 0));
});

it('skips follow-up plans that are stored but empty', function () {
    $student = homeStudent();

    homeAppointment($student, 'completed', now()->subDay()->setTime(9, 0)->toDateTimeString(), [
        'follow_up_plan' => [],
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page->has('careNotes', 0));
});

it('requires authentication', function () {
    $this->get('/student/home')->assertRedirect(route('patient.login'));
    $this->get('/employee/home')->assertRedirect(route('patient.login'));
});

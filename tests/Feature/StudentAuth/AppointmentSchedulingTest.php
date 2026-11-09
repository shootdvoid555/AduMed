<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Illuminate\Support\Facades\Hash;

test('authenticated student can view scheduling page with appointments', function () {
    $student = Student::query()->create([
        'student_number' => 202602101,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $otherStudent = Student::query()->create([
        'student_number' => 202602999,
        'first_name' => 'Other',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Sample Student',
        'id_number' => '202602101',
        'scheduled_at' => Carbon::now()->addDays(3),
        'reason' => 'Tooth pain check',
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);

    StudentAppointment::query()->create([
        'student_number' => $otherStudent->student_number,
        'full_name' => 'Other Student',
        'id_number' => '202602999',
        'scheduled_at' => Carbon::now()->addDays(4),
        'reason' => 'Should not be visible',
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'SV Clinic',
        'status' => 'pending',
    ]);

    // Appointments are listed in Appointment History, not on the booking page.
    $this->actingAs($student, 'student')->get('/student/appointments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('StudentAppointments/SchedulingScaffold')
            ->missing('appointments'));

    $this->actingAs($student, 'student')->get('/student/appointments/history')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('StudentAppointments/History')
            ->has('appointments', 1)
            ->where('appointments.0.reason', 'Tooth pain check'));
});

test('authenticated student can schedule an appointment', function () {
    $student = Student::query()->create([
        'student_number' => 202602102,
        'first_name' => 'Sample',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $scheduledAt = bookableSlot(2)->format('Y-m-d H:i:s');

    $response = $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Sample Student Two',
        'id_number' => '202602102',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Routine cleaning',
    ]);

    $response->assertRedirect(route('student.appointments.index', absolute: false));

    // 'reason' is excluded here and checked separately below: it's encrypted
    // at rest (see StudentAppointment::casts()), so the raw DB row no longer
    // contains the plaintext assertDatabaseHas would match against.
    $this->assertDatabaseHas('student_appointments', [
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => '202602102',
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);

    $appointment = StudentAppointment::query()
        ->where('student_number', $student->student_number)
        ->where('full_name', $student->name)
        ->firstOrFail();

    expect($appointment->reason)->toBe('Routine cleaning');
});

test('student cannot book a time slot already reserved at the same branch', function () {
    $firstStudent = Student::query()->create([
        'student_number' => 202602106,
        'first_name' => 'First',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $secondStudent = Student::query()->create([
        'student_number' => 202602107,
        'first_name' => 'Second',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $scheduledAt = bookableSlot(2)->format('Y-m-d H:i:s');

    $this->actingAs($firstStudent, 'student')->post('/student/appointments', [
        'full_name' => 'Reserved Student',
        'id_number' => '202602106',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Original booking',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($secondStudent, 'student')->post('/student/appointments', [
        'full_name' => 'Blocked Student',
        'id_number' => '202602107',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Conflicting booking',
    ])->assertInvalid(['scheduled_at']);

    $this->assertDatabaseCount('student_appointments', 1);
});

test('student can book a time slot reserved at a different branch', function () {
    $firstStudent = Student::query()->create([
        'student_number' => 202602106,
        'first_name' => 'First',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $secondStudent = Student::query()->create([
        'student_number' => 202602107,
        'first_name' => 'Second',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $scheduledAt = bookableSlot(2)->format('Y-m-d H:i:s');

    $this->actingAs($firstStudent, 'student')->post('/student/appointments', [
        'full_name' => 'Reserved Student',
        'id_number' => '202602106',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Original booking',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($secondStudent, 'student')->post('/student/appointments', [
        'full_name' => 'Blocked Student',
        'id_number' => '202602107',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'Conflicting booking',
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('student_appointments', 2);
});

test('student can only book cleaning once per semester', function () {
    $student = Student::query()->create([
        'student_number' => 202602108,
        'first_name' => 'Cleaning',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $scheduledAt = bookableSlot(2)->format('Y-m-d H:i:s');

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Cleaning Student',
        'id_number' => '202602108',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'First cleaning',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Cleaning Student',
        'id_number' => '202602108',
        'scheduled_at' => bookableSlot(3)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Second cleaning in same semester',
    ])->assertInvalid(['appointment_type']);
});

test('student can rebook cleaning in same semester after cancelling previous appointment', function () {
    $student = Student::query()->create([
        'student_number' => 202602110,
        'first_name' => 'Rebook',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $firstResponse = $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Rebook Student',
        'id_number' => '202602110',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Initial booking',
    ]);

    $firstResponse->assertRedirect(route('student.appointments.index', absolute: false));

    $firstAppointment = StudentAppointment::query()
        ->where('student_number', $student->student_number)
        ->where('appointment_type', 'Cleaning')
        ->firstOrFail();

    $this->actingAs($student, 'student')
        ->patch(route('student.appointments.cancel', $firstAppointment))
        ->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Rebook Student',
        'id_number' => '202602110',
        'scheduled_at' => bookableSlot(4)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Rebook after cancel',
    ])->assertRedirect(route('student.appointments.index', absolute: false));
});

test('student can only book pasta once per semester', function () {
    $student = Student::query()->create([
        'student_number' => 202602109,
        'first_name' => 'Pasta',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $scheduledAt = bookableSlot(2)->format('Y-m-d H:i:s');

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Pasta Student',
        'id_number' => '202602109',
        'scheduled_at' => $scheduledAt,
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'First pasta appointment',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Pasta Student',
        'id_number' => '202602109',
        'scheduled_at' => bookableSlot(4)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Second pasta in same semester',
    ])->assertInvalid(['appointment_type']);
});

test('student cannot book pasta after cleaning in the same semester at the same branch', function () {
    $student = Student::query()->create([
        'student_number' => 202602111,
        'first_name' => 'Dental',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602111',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Cleaning first',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602111',
        'scheduled_at' => bookableSlot(3)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Pasta same semester, same branch',
    ])->assertInvalid(['appointment_type']);

    $this->assertDatabaseCount('student_appointments', 1);
});

test('student cannot book pasta after cleaning in the same semester at a different branch', function () {
    $student = Student::query()->create([
        'student_number' => 202602112,
        'first_name' => 'Dental',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602112',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Cleaning at CS',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602112',
        'scheduled_at' => bookableSlot(3)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'Pasta at a different branch, same semester',
    ])->assertInvalid(['appointment_type']);

    $this->assertDatabaseCount('student_appointments', 1);
});

test('student cannot book cleaning after pasta in the same semester at a different branch', function () {
    $student = Student::query()->create([
        'student_number' => 202602113,
        'first_name' => 'Dental',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602113',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'Pasta at SV',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602113',
        'scheduled_at' => bookableSlot(3)->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Cleaning at a different branch, same semester',
    ])->assertInvalid(['appointment_type']);

    $this->assertDatabaseCount('student_appointments', 1);
});

test('student can book cleaning and pasta in different semesters at different branches', function () {
    $student = Student::query()->create([
        'student_number' => 202602114,
        'first_name' => 'Dental',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    // month <= 6 is S1; the next date is pushed into S2 of the same year.
    $firstSemesterDate = bookableSlot(1, '09:00', Carbon::create(Carbon::now()->year + 1, 3, 14));
    $secondSemesterDate = bookableSlot(1, '09:00', Carbon::create(Carbon::now()->year + 1, 9, 14));

    // Both dates are months out; book each from within the booking horizon.
    $this->travelTo($firstSemesterDate->copy()->subWeek());

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602114',
        'scheduled_at' => $firstSemesterDate->format('Y-m-d H:i:s'),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'Cleaning in S1',
    ])->assertRedirect(route('student.appointments.index', absolute: false));

    $this->travelTo($secondSemesterDate->copy()->subWeek());

    $this->actingAs($student, 'student')->post('/student/appointments', [
        'full_name' => 'Dental Student',
        'id_number' => '202602114',
        'scheduled_at' => $secondSemesterDate->format('Y-m-d H:i:s'),
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'Pasta in S2',
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('student_appointments', 2);
});

test('student can book general appointments at different branches without the dental restriction', function () {
    $firstStudent = Student::query()->create([
        'student_number' => 202602115,
        'first_name' => 'General',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $secondStudent = Student::query()->create([
        'student_number' => 202602116,
        'first_name' => 'General',
        'last_name' => 'StudentTwo',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $this->actingAs($firstStudent, 'student')->post('/student/appointments', [
        'full_name' => 'General Student',
        'id_number' => '202602115',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'General',
        'clinic_branch' => 'CS Clinic',
        'reason' => 'General checkup at CS',
    ])->assertSessionHasNoErrors();

    $this->actingAs($firstStudent, 'student')->post('/student/appointments', [
        'full_name' => 'General Student',
        'id_number' => '202602115',
        'scheduled_at' => bookableSlot(4)->format('Y-m-d H:i:s'),
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'General checkup at SV, same semester',
    ])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('student_appointments', 2);
});

test('guest cannot schedule an appointment', function () {
    $this->post('/student/appointments', [
        'full_name' => 'Guest Student',
        'id_number' => 'GUEST-0001',
        'scheduled_at' => bookableSlot(2)->format('Y-m-d H:i:s'),
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'reason' => 'Test',
    ])->assertRedirect('/patient/login');
});

test('student can cancel own pending appointment by deleting it', function () {
    $student = Student::query()->create([
        'student_number' => 202602103,
        'first_name' => 'Student',
        'last_name' => 'Three',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $appointment = StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Student Three',
        'id_number' => '202602103',
        'scheduled_at' => Carbon::now()->addDays(4),
        'reason' => 'Bracket concern',
        'appointment_type' => 'Pasta',
        'clinic_branch' => 'CS Clinic',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($student, 'student')
        ->patch(route('student.appointments.cancel', $appointment));

    $response->assertRedirect(route('student.appointments.index', absolute: false));

    $this->assertDatabaseMissing('student_appointments', [
        'id' => $appointment->id,
    ]);
});

test('student cannot cancel another students appointment', function () {
    $student = Student::query()->create([
        'student_number' => 202602104,
        'first_name' => 'My',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $otherStudent = Student::query()->create([
        'student_number' => 202602105,
        'first_name' => 'Other',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
    ]);

    $appointment = StudentAppointment::query()->create([
        'student_number' => $otherStudent->student_number,
        'full_name' => 'Other Student',
        'id_number' => '202602105',
        'scheduled_at' => Carbon::now()->addDays(5),
        'reason' => 'Other student record',
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'status' => 'pending',
    ]);

    $this->actingAs($student, 'student')
        ->patch(route('student.appointments.cancel', $appointment))
        ->assertForbidden();
});

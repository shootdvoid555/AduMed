<?php

use App\Jobs\SendAppointmentRemindersJob;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentReminderNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function reminderStudent(int $number = 202600001): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Reminder',
        'last_name' => 'Student',
        'email' => "student{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function reminderEmployee(int $number = 2026000001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Reminder',
        'last_name' => 'Employee',
        'email' => "employee{$number}@example.com",
        'phone' => '09181234567',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);
}

/**
 * The original job filtered whereDate('appointment_date', ...), but the booking
 * flow only ever writes scheduled_at — appointment_date is stamped at triage,
 * on visits that already happened. The job therefore never matched a single
 * upcoming appointment.
 */
it('reminds about an appointment that only has scheduled_at set', function () {
    Notification::fake();

    $student = reminderStudent();

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Reminder Student',
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDay()->setTime(9, 0),
        'appointment_date' => null,
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);

    (new SendAppointmentRemindersJob)->handle();

    Notification::assertSentTo($student, AppointmentReminderNotification::class);
});

it('reminds an employee about their own appointment', function () {
    Notification::fake();

    $employee = reminderEmployee();

    StudentAppointment::query()->create([
        'employee_number' => $employee->employee_number,
        'full_name' => 'Reminder Employee',
        'id_number' => (string) $employee->employee_number,
        'scheduled_at' => now()->addDay()->setTime(11, 0),
        'appointment_type' => 'General',
        'clinic_branch' => 'SV Clinic',
        'status' => 'approved',
    ]);

    (new SendAppointmentRemindersJob)->handle();

    Notification::assertSentTo($employee, AppointmentReminderNotification::class);
});

it('does not remind twice when the hourly schedule runs again', function () {
    Notification::fake();

    $student = reminderStudent();

    $appointment = StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Reminder Student',
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDay()->setTime(13, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);

    (new SendAppointmentRemindersJob)->handle();
    (new SendAppointmentRemindersJob)->handle();

    Notification::assertSentToTimes($student, AppointmentReminderNotification::class, 1);
    expect($appointment->fresh()->reminder_sent_at)->not->toBeNull();
});

it('ignores appointments that are not approved', function () {
    Notification::fake();

    $student = reminderStudent();

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Reminder Student',
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDay()->setTime(15, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);

    (new SendAppointmentRemindersJob)->handle();

    Notification::assertNothingSent();
});

/**
 * Timezone regression. At 22:00 Manila on the 13th, "tomorrow" is the 14th —
 * under the old UTC app timezone the same instant was 14:00 on the 13th, so the
 * job looked at the wrong day for eight hours of every day.
 */
it('resolves tomorrow in Manila time, not UTC', function () {
    Notification::fake();

    $this->travelTo(Carbon::parse('2026-09-13 22:00', 'Asia/Manila'));

    $student = reminderStudent();

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => 'Reminder Student',
        'id_number' => (string) $student->student_number,
        'scheduled_at' => '2026-09-14 09:00:00',
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);

    (new SendAppointmentRemindersJob)->handle();

    Notification::assertSentTo($student, AppointmentReminderNotification::class);
});

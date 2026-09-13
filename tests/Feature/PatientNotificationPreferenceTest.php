<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Hash;

function preferenceStudent(array $preferences = []): Student
{
    return Student::query()->create(array_merge([
        'student_number' => 202601100,
        'first_name' => 'Pref',
        'last_name' => 'Student',
        'email' => 'pref@example.com',
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ], $preferences));
}

function preferenceAppointment(Student $student): StudentAppointment
{
    return StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDay()->setTime(9, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);
}

it('sends on every channel by default', function () {
    $student = preferenceStudent();
    $channels = (new AppointmentStatusChangedNotification(preferenceAppointment($student), 'approved'))
        ->via($student);

    expect($channels)->toBe(['database', 'mail', 'sms']);
});

it('drops the mail channel when the patient opted out of email', function () {
    $student = preferenceStudent(['email_opt_out' => true]);
    $appointment = preferenceAppointment($student);

    expect((new AppointmentStatusChangedNotification($appointment, 'approved'))->via($student))
        ->toBe(['database', 'sms']);

    expect((new AppointmentReminderNotification($appointment))->via($student))
        ->toBe(['database', 'sms']);
});

it('still routes SMS but sends nowhere once the patient opts out of SMS', function () {
    $student = preferenceStudent(['sms_opt_out' => true]);

    // The channel stays in via() — RoutesSmsNotifications is the seam that
    // silences it, by refusing to hand back a destination number.
    expect((new AppointmentStatusChangedNotification(preferenceAppointment($student), 'approved'))->via($student))
        ->toContain('sms')
        ->and($student->routeNotificationForSms())->toBeNull();
});

it('still emails the activation link to a patient who opted out of email', function () {
    // Opting out must not be able to lock someone out of their own account.
    $student = preferenceStudent(['email_opt_out' => true]);

    expect((new PatientAccountCreatedNotification($student))->via($student))
        ->toContain('mail');
});

it('drops the mail channel when the patient has no email at all', function () {
    $student = preferenceStudent(['email' => null]);

    expect((new AppointmentStatusChangedNotification(preferenceAppointment($student), 'approved'))->via($student))
        ->toBe(['database', 'sms']);
});

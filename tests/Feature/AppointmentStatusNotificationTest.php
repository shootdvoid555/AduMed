<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Notifications\AppointmentStatusChangedNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function pendingAppointmentFor(Student|Employee $patient): StudentAppointment
{
    $column = $patient instanceof Student ? 'student_number' : 'employee_number';

    return StudentAppointment::query()->create([
        $column => $patient->getKey(),
        'full_name' => $patient->name,
        'id_number' => (string) $patient->getKey(),
        'scheduled_at' => now()->addDays(3)->setTime(9, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);
}

function statusTestStudent(int $number = 202600200): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Status',
        'last_name' => 'Student',
        'email' => "status{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

it('notifies the patient when staff approve an appointment', function () {
    Notification::fake();

    $student = statusTestStudent();
    $appointment = pendingAppointmentFor($student);

    $this->actingAs(User::factory()->create())
        ->patchJson("/clinic/appointments/{$appointment->id}/approve")
        ->assertOk();

    Notification::assertSentTo(
        $student,
        AppointmentStatusChangedNotification::class,
        fn (AppointmentStatusChangedNotification $n): bool => $n->status === 'approved',
    );
});

/**
 * The double-click regression: approve() returns success idempotently, and that
 * early-return branch must not send a second notification — a staff member
 * clicking twice must not text the patient twice.
 */
it('does not notify twice when staff approve twice', function () {
    Notification::fake();

    $student = statusTestStudent(202600201);
    $appointment = pendingAppointmentFor($student);
    $staff = User::factory()->create();

    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/approve")->assertOk();
    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/approve")->assertOk();

    Notification::assertSentToTimes($student, AppointmentStatusChangedNotification::class, 1);
});

it('does not notify twice when staff reject twice', function () {
    Notification::fake();

    $student = statusTestStudent(202600202);
    $appointment = pendingAppointmentFor($student);
    $staff = User::factory()->create();

    $payload = ['remark' => 'The clinic is closed that afternoon.'];

    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/reject", $payload)->assertOk();
    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/reject", $payload)->assertOk();

    Notification::assertSentToTimes($student, AppointmentStatusChangedNotification::class, 1);
});

it('does not notify twice when staff reschedule twice', function () {
    Notification::fake();

    $student = statusTestStudent(202600203);
    $appointment = pendingAppointmentFor($student);
    $staff = User::factory()->create();

    $slot = openSlotAt(now()->addWeek()->setTime(11, 0));

    $payload = [
        'remark' => 'Please pick another slot.',
        'proposed_scheduled_at' => $slot->toDateTimeString(),
    ];

    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/reschedule", $payload)->assertOk();

    // The second click is refused rather than silently re-offering: the row is
    // no longer pending once an offer is outstanding.
    $this->actingAs($staff)->patchJson("/clinic/appointments/{$appointment->id}/reschedule", $payload)->assertStatus(409);

    Notification::assertSentToTimes($student, AppointmentStatusChangedNotification::class, 1);
});

it('notifies an employee patient, not just students', function () {
    Notification::fake();

    $employee = Employee::query()->create([
        'employee_number' => 2026000200,
        'first_name' => 'Status',
        'last_name' => 'Employee',
        'email' => 'status.employee@example.com',
        'phone' => '09181234567',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);

    $appointment = pendingAppointmentFor($employee);

    $this->actingAs(User::factory()->create())
        ->patchJson("/clinic/appointments/{$appointment->id}/approve")
        ->assertOk();

    Notification::assertSentTo($employee, AppointmentStatusChangedNotification::class);
});

it('carries the staff remark through to the patient', function () {
    Notification::fake();

    $student = statusTestStudent(202600204);
    $appointment = pendingAppointmentFor($student);

    $this->actingAs(User::factory()->create())
        ->patchJson("/clinic/appointments/{$appointment->id}/reject", [
            'remark' => 'The dentist is on leave that week.',
        ])->assertOk();

    Notification::assertSentTo(
        $student,
        AppointmentStatusChangedNotification::class,
        fn (AppointmentStatusChangedNotification $n): bool => $n->remark === 'The dentist is on leave that week.',
    );
});

it('keeps every SMS body inside one plain-ASCII segment', function () {
    $student = statusTestStudent(202600205);
    $appointment = pendingAppointmentFor($student);

    foreach (['approved', 'rejected', 'rescheduled'] as $status) {
        $sms = (new AppointmentStatusChangedNotification($appointment, $status))->toSms($student);

        expect(strlen($sms))->toBeLessThanOrEqual(155)
            // Any non-GSM character silently drops the segment size to 70.
            ->and(preg_match('/[^\x20-\x7E]/', $sms))->toBe(0);
    }
});

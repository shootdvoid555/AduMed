<?php

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Rbac\Role;
use Carbon\Carbon;

function appointmentAuditStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
        'must_change_password' => false,
        'birthdate' => '2000-01-01',
    ]);
}

function pendingAppointment(int $studentNumber, Carbon $when): StudentAppointment
{
    appointmentAuditStudent($studentNumber);

    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'status' => 'pending',
        'appointment_type' => 'General',
        'scheduled_at' => $when,
    ]);
}

it('audits an approve with the old and new status', function () {
    $staff = staffUser(Role::NURSE);
    $appointment = pendingAppointment(6001, now()->addDay());

    $this->actingAs($staff)->patch(route('clinic.appointments.approve', $appointment))->assertOk();

    $row = AuditLog::where('action', AuditLog::APPOINTMENT_APPROVED)->where('subject_id', (string) $appointment->id)->first();

    expect($row)->not->toBeNull();
    expect($row->changes['status'])->toBe(['pending', 'approved']);
    expect($row->user_id)->toBe($staff->id);
});

it('audits a reject with the old and new status', function () {
    $staff = staffUser(Role::NURSE);
    $appointment = pendingAppointment(6002, now()->addDay());

    $this->actingAs($staff)->patch(route('clinic.appointments.reject', $appointment), ['remark' => 'No slot'])->assertOk();

    $row = AuditLog::where('action', AuditLog::APPOINTMENT_REJECTED)->where('subject_id', (string) $appointment->id)->first();

    expect($row->changes['status'])->toBe(['pending', 'rejected']);
    expect($row->changes['rejection_note'])->toBe('changed');
});

it('audits a reschedule with the proposed time, not scheduled_at', function () {
    $staff = staffUser(Role::NURSE);
    $appointment = pendingAppointment(6003, now()->addDay());
    $proposed = now()->addDays(2);

    openSlotAt($proposed);

    $this->actingAs($staff)->patch(route('clinic.appointments.reschedule', $appointment), [
        'proposed_scheduled_at' => $proposed->toDateTimeString(),
    ])->assertOk();

    $row = AuditLog::where('action', AuditLog::APPOINTMENT_RESCHEDULED)->where('subject_id', (string) $appointment->id)->first();

    expect($row->changes['status'])->toBe(['pending', 'rescheduled']);
    expect($row->changes)->toHaveKey('proposed_scheduled_at');
});

it('audits a completion and sets completed_by to the acting staff member', function () {
    $staff = staffUser(Role::NURSE);
    $appointment = StudentAppointment::create([
        'student_number' => appointmentAuditStudent(6004)->student_number,
        'status' => 'approved',
        'appointment_type' => 'General',
        'scheduled_at' => now()->addHour(),
    ]);

    $this->actingAs($staff)->patch(route('clinic.appointments.status', $appointment), ['status' => 'completed'])->assertOk();

    $appointment->refresh();
    expect($appointment->status)->toBe('completed');
    expect($appointment->completed_by)->toBe($staff->clinicStaff->id);
    expect($appointment->completed_at)->not->toBeNull();

    $row = AuditLog::where('action', AuditLog::APPOINTMENT_COMPLETED)->where('subject_id', (string) $appointment->id)->first();
    expect($row->changes['status'])->toBe(['approved', 'completed']);
});

it('audits a patient cancellation with no staff actor', function () {
    $student = appointmentAuditStudent(6005);
    $appointment = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'approved',
        'appointment_type' => 'General',
        'scheduled_at' => now()->addDay(),
    ]);

    $this->actingAs($student, 'student')
        ->patch(route('student.appointments.cancel', $appointment))
        ->assertRedirect();

    $row = AuditLog::where('action', AuditLog::APPOINTMENT_CANCELLED)->where('subject_id', (string) $appointment->id)->first();

    expect($row)->not->toBeNull();
    expect($row->user_id)->toBeNull();
    expect($row->role)->toBeNull();
    expect($row->changes['by'])->toBe('patient');
    expect($row->changes['status'])->toBe(['approved', 'cancelled']);
});

<?php

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Support\Facades\Artisan;

function autoMissedStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

it('writes one system row with the count when appointments are marked missed', function () {
    autoMissedStudent(7001);
    autoMissedStudent(7002);

    StudentAppointment::create([
        'student_number' => 7001,
        'status' => 'approved',
        'appointment_type' => 'General',
        'scheduled_at' => now()->subMinutes(45),
    ]);
    StudentAppointment::create([
        'student_number' => 7002,
        'status' => 'approved',
        'appointment_type' => 'General',
        'scheduled_at' => now()->subMinutes(40),
    ]);

    Artisan::call('appointments:mark-missed');

    $row = AuditLog::where('action', AuditLog::APPOINTMENTS_AUTO_MISSED)->latest('id')->first();

    expect($row)->not->toBeNull();
    expect($row->user_id)->toBeNull();
    expect($row->role)->toBe('system');
    expect($row->changes['count'])->toBe(2);
});

it('writes nothing when no appointment is overdue', function () {
    Artisan::call('appointments:mark-missed');

    expect(AuditLog::where('action', AuditLog::APPOINTMENTS_AUTO_MISSED)->exists())->toBeFalse();
});

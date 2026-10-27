<?php

use App\Models\Clinic;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;

function footTrafficStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function footTrafficAppointment(int $studentNumber, array $attributes): StudentAppointment
{
    footTrafficStudent($studentNumber);

    return StudentAppointment::create(array_merge([
        'student_number' => $studentNumber,
        'appointment_type' => 'General',
        'status' => 'completed',
    ], $attributes));
}

it('counts every status, including a cancelled row with no slot time', function () {
    $day = CarbonImmutable::parse('2026-06-10');
    $range = ReportRange::fromInput('2026-06-10', '2026-06-10');

    footTrafficAppointment(1001, ['status' => 'completed', 'scheduled_at' => $day->setTime(9, 0)]);
    footTrafficAppointment(1002, ['status' => 'rejected', 'scheduled_at' => $day->setTime(10, 0)]);
    footTrafficAppointment(1003, ['status' => 'missed', 'scheduled_at' => $day->setTime(11, 0)]);
    // A cancelled appointment with no scheduled_at at all: falls back to appointment_date.
    footTrafficAppointment(1004, ['status' => 'cancelled', 'scheduled_at' => null, 'appointment_date' => $day]);

    $rows = App\Services\Reports\ReportRegistry::find('foot-traffic')->rows([], $range, null);

    expect($rows)->toHaveCount(1);
    $row = $rows->first();

    expect($row['total'])->toBe(4);
    expect($row['completed'])->toBe(1);
    expect($row['rejected'])->toBe(1);
    expect($row['missed'])->toBe(1);
    expect($row['cancelled'])->toBe(1);
    expect($row['total'])->toBe($row['completed'] + $row['cancelled'] + $row['missed'] + $row['rejected'] + $row['other']);
});

it('counts an approved appointment 31 minutes past its time as missed', function () {
    $day = CarbonImmutable::parse('2026-06-10');
    $range = ReportRange::fromInput('2026-06-10', '2026-06-10');

    footTrafficAppointment(1005, [
        'status' => 'approved',
        'scheduled_at' => now()->subMinutes(31),
    ]);

    $rows = App\Services\Reports\ReportRegistry::find('foot-traffic')->rows([], ReportRange::fromInput(now()->toDateString(), now()->toDateString()), null);

    expect($rows->first()['missed'])->toBe(1);
    expect($rows->first()['other'])->toBe(0);
});

it('scopes foot traffic to the requested clinic', function () {
    $main = Clinic::create(['name' => 'Main Clinic']);
    $other = Clinic::create(['name' => 'Other Clinic']);
    $day = CarbonImmutable::parse('2026-06-10');
    $range = ReportRange::fromInput('2026-06-10', '2026-06-10');

    footTrafficAppointment(1006, ['status' => 'completed', 'scheduled_at' => $day->setTime(9, 0), 'clinic_id' => $main->id]);
    footTrafficAppointment(1007, ['status' => 'completed', 'scheduled_at' => $day->setTime(10, 0), 'clinic_id' => $other->id]);

    $rows = App\Services\Reports\ReportRegistry::find('foot-traffic')->rows([], $range, $main->id);

    expect($rows->first()['total'])->toBe(1);
});

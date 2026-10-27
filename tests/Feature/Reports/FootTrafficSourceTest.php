<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;

function sourceStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function sourceAppointment(int $studentNumber, string $source, string $status, CarbonImmutable $when): StudentAppointment
{
    sourceStudent($studentNumber);

    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'status' => $status,
        'source' => $source,
        'scheduled_at' => $when,
    ]);
}

it('splits online and walk-in counts, and each toggle returns the matching rows', function () {
    $day = CarbonImmutable::parse('2026-07-01');
    $range = ReportRange::fromInput('2026-07-01', '2026-07-01');

    sourceAppointment(4001, 'online', 'approved', $day->setTime(9, 0));
    sourceAppointment(4002, 'online', 'rejected', $day->setTime(10, 0));
    sourceAppointment(4003, 'walk_in', 'completed', $day->setTime(11, 0));
    sourceAppointment(4004, 'walk_in', 'completed', $day->setTime(12, 0));

    $definition = App\Services\Reports\ReportRegistry::find('foot-traffic');

    $all = $definition->rows(['source' => 'all'], $range, null)->first();
    expect($all['total'])->toBe(4);
    expect($all['online'])->toBe(2);
    expect($all['walk_in'])->toBe(2);
    expect($all['online'] + $all['walk_in'])->toBe($all['total']);

    $online = $definition->rows(['source' => 'online'], $range, null)->first();
    expect($online['total'])->toBe(2);

    $walkIn = $definition->rows(['source' => 'walk_in'], $range, null)->first();
    expect($walkIn['total'])->toBe(2);
});

it('hides Rejected and Pending columns only in the Walk-in view', function () {
    $definition = App\Services\Reports\ReportRegistry::find('foot-traffic');

    $allKeys = array_column($definition->columns(['source' => 'all']), 'key');
    $onlineKeys = array_column($definition->columns(['source' => 'online']), 'key');
    $walkInKeys = array_column($definition->columns(['source' => 'walk_in']), 'key');

    expect($allKeys)->toContain('rejected', 'other');
    expect($onlineKeys)->toContain('rejected', 'other');
    expect($walkInKeys)->not->toContain('rejected', 'other');
});

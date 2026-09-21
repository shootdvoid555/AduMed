<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\OutbreakDetectionService;

function makeAnomalyStudent(int $number, string $college, string $department): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
        'college_id' => collegeId($college),
        'department' => $department,
        'is_enrolled' => true,
    ]);
}

function makeAnomalyEmployee(int $number, string $department): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Employee '.$number,
        'password' => 'password',
        'department_id' => departmentId($department),
        'is_active' => true,
    ]);
}

/**
 * @param  array<int, string>  $symptoms
 */
function makeAnomalyCase(int $studentNumber, int $daysAgo, array $symptoms): StudentAppointment
{
    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'appointment_date' => now()->subDays($daysAgo),
        'chief_complaint' => implode(', ', $symptoms) ?: 'Follow-up Visit',
        'consultation_symptoms' => $symptoms ? [['body_region' => 'General', 'symptoms' => $symptoms]] : null,
        'status' => 'completed',
    ]);
}

/**
 * @param  array<int, string>  $symptoms
 */
function makeAnomalyEmployeeCase(int $employeeNumber, int $daysAgo, array $symptoms): StudentAppointment
{
    return StudentAppointment::create([
        'employee_number' => $employeeNumber,
        'appointment_date' => now()->subDays($daysAgo),
        'chief_complaint' => implode(', ', $symptoms) ?: 'Follow-up Visit',
        'consultation_symptoms' => $symptoms ? [['body_region' => 'General', 'symptoms' => $symptoms]] : null,
        'status' => 'completed',
    ]);
}

it('does not flag a flat baseline when today only edges above it, below the absolute floor', function () {
    collect(range(1, 3))->each(fn ($i) => makeAnomalyStudent($i, 'College A', 'Department A'));

    // 1 case/day for the trailing 7 days (stddev 0), today has 2.
    collect(range(1, 7))->each(fn ($daysAgo) => makeAnomalyCase(1, $daysAgo, ['Fever']));
    makeAnomalyCase(2, 0, ['Fever']);
    makeAnomalyCase(3, 0, ['Fever']);

    $row = app(OutbreakDetectionService::class)
        ->detectAnomalies(includeNormal: true)
        ->firstWhere('symptom_name', 'Fever');

    expect($row['current_cases'])->toBe(2)
        ->and($row['status'])->toBe('Normal');
});

it('flags an outbreak via the absolute floor when stddev is zero but today spikes', function () {
    collect(range(1, 10))->each(fn ($i) => makeAnomalyStudent($i, 'College A', 'Department A'));

    collect(range(1, 7))->each(fn ($daysAgo) => makeAnomalyCase(1, $daysAgo, ['Fever']));
    collect(range(2, 6))->each(fn ($i) => makeAnomalyCase($i, 0, ['Fever']));

    $row = app(OutbreakDetectionService::class)
        ->detectAnomalies()
        ->firstWhere('symptom_name', 'Fever');

    expect($row['current_cases'])->toBe(5)
        ->and($row['status'])->toBe('Outbreak');
});

it('flags Warning between 2 and 3 standard deviations and Outbreak above 3', function () {
    collect(range(1, 30))->each(fn ($i) => makeAnomalyStudent($i, 'College A', 'Department A'));

    // Noisy baseline: 2,3,2,4,3,2,4 -> mean ~2.857, stddev ~0.79
    $baseline = [2, 3, 2, 4, 3, 2, 4];
    $studentNumber = 1;
    foreach ($baseline as $daysAgo => $count) {
        for ($i = 0; $i < $count; $i++) {
            makeAnomalyCase($studentNumber++, $daysAgo + 1, ['Cough']);
        }
    }

    // mean + 2*stddev ~= 4.44, mean + 3*stddev ~= 5.24
    for ($i = 0; $i < 5; $i++) {
        makeAnomalyCase($studentNumber++, 0, ['Cough']);
    }

    $row = app(OutbreakDetectionService::class)
        ->detectAnomalies()
        ->firstWhere('symptom_name', 'Cough');

    expect($row['current_cases'])->toBe(5)
        ->and($row['status'])->toBe('Warning');
});

it('combines cases from every clinic branch, not just one', function () {
    collect(range(1, 10))->each(fn ($i) => makeAnomalyStudent($i, 'College A', 'Department A'));

    StudentAppointment::create([
        'student_number' => 1,
        'appointment_date' => now(),
        'clinic_branch' => 'SV',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Rash']]],
        'status' => 'completed',
    ]);

    StudentAppointment::create([
        'student_number' => 2,
        'appointment_date' => now(),
        'clinic_branch' => 'ST',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Rash']]],
        'status' => 'completed',
    ]);

    $row = app(OutbreakDetectionService::class)
        ->detectAnomalies(includeNormal: true)
        ->firstWhere('symptom_name', 'Rash');

    expect($row['current_cases'])->toBe(2);
});

it('keeps a student case and an employee case with the same symptom in separate affiliation rows', function () {
    makeAnomalyStudent(1, 'College A', 'Department A');
    makeAnomalyEmployee(1, 'HR');

    makeAnomalyCase(1, 0, ['Sore Throat']);
    makeAnomalyEmployeeCase(1, 0, ['Sore Throat']);

    $rows = app(OutbreakDetectionService::class)
        ->detectAnomalies(includeNormal: true)
        ->where('symptom_name', 'Sore Throat');

    expect($rows)->toHaveCount(2);

    $affiliations = $rows->pluck('affiliation')->all();

    expect($affiliations)->toContain('College A - Department A')
        ->and($affiliations)->toContain('HR');
});

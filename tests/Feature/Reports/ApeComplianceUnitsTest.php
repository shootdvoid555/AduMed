<?php

use App\Models\ApeRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Reports\Definitions\ApeCompliance;
use App\Support\AcademicYear;

function apeUnitsEmployee(int $number, int $departmentId): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'Emp'.$number,
        'last_name' => sprintf('Last%03d', $number),
        'email' => "ape-units-employee{$number}@example.com",
        'password' => 'password',
        'department_id' => $departmentId,
        'is_active' => true,
    ]);
}

function apeUnitsStudentAssistant(int $number, string $department): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Sa'.$number,
        'last_name' => sprintf('Last%03d', $number),
        'email' => "ape-units-student{$number}@example.com",
        'password' => 'password',
        'is_student_assistant' => true,
        'student_assistant_department' => $department,
        'is_active' => true,
    ]);
}

function apeUnitsPlainStudent(int $number, ?int $collegeId): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Reg'.$number,
        'last_name' => sprintf('Last%03d', $number),
        'email' => "ape-units-plain{$number}@example.com",
        'password' => 'password',
        'college_id' => $collegeId,
        'is_active' => true,
    ]);
}

it('keeps employees out of the student-assistant view, and lists departments as its unit options', function () {
    $department = Department::create(['name' => 'ApeUnits HR Department', 'is_active' => true]);
    apeUnitsEmployee(5001, $department->id);
    apeUnitsPlainStudent(5002, null);

    $definition = app(ApeCompliance::class);

    $employeeRows = $definition->rows(['person_type' => 'employees'], null, null);
    expect($employeeRows->pluck('name'))->toContain('Emp5001 Last5001');
    expect($employeeRows->pluck('name'))->not->toContain('Reg5002 Last5002');

    expect($definition->unitOptions('employees'))->toContain('ApeUnits HR Department');
});

it('filters student assistants by their assigned department, not college', function () {
    apeUnitsStudentAssistant(5003, 'ApeUnits Library');
    apeUnitsPlainStudent(5004, null);

    $definition = app(ApeCompliance::class);

    $assistantRows = $definition->rows(['person_type' => 'student_assistants'], null, null);
    expect($assistantRows->pluck('name'))->toContain('Sa5003 Last5003');
    expect($assistantRows->pluck('name'))->not->toContain('Reg5004 Last5004');
    expect($assistantRows->firstWhere('name', 'Sa5003 Last5003')['college'])->toBe('ApeUnits Library');
});

it('does not offer regular students: a retired students value falls back to student assistants', function () {
    apeUnitsStudentAssistant(5005, 'ApeUnits Registrar');
    apeUnitsPlainStudent(5009, null);

    $definition = app(ApeCompliance::class);

    expect(ApeCompliance::PERSON_TYPES)->toBe(['student_assistants', 'employees']);

    foreach ([[], ['person_type' => 'students']] as $filters) {
        $rows = $definition->rows($filters, null, null);

        expect($rows->pluck('name'))->toContain('Sa5005 Last5005')
            ->and($rows->pluck('name'))->not->toContain('Reg5009 Last5009');
    }
});

it('computes a summary total registered count that matches a manual count, with no divide by zero', function () {
    $department = Department::create(['name' => 'ApeUnits Finance', 'is_active' => true]);
    apeUnitsEmployee(5006, $department->id);
    apeUnitsEmployee(5007, $department->id);

    $definition = app(ApeCompliance::class);
    $summary = $definition->summaryRows(['person_type' => 'employees']);
    $financeRow = $summary->firstWhere('unit', 'ApeUnits Finance');

    expect($financeRow['total_registered'])->toBe(2);
    expect($financeRow['cleared'])->toBe(0);
    expect($financeRow['compliance_pct'])->toBe(0.0);

    $totalRow = $summary->firstWhere('unit', 'Total');
    expect($totalRow['total_registered'])->toBe($summary->where('unit', '!=', 'Total')->sum('total_registered'));
});

it('counts a cleared APE record correctly using the S:/E: prefixed lookup key', function () {
    $department = Department::create(['name' => 'ApeUnits Records', 'is_active' => true]);
    apeUnitsEmployee(5008, $department->id);
    $year = AcademicYear::current();

    ApeRecord::create([
        'employee_number' => 5008,
        'academic_year' => $year,
        'status' => 'cleared',
    ]);

    $definition = app(ApeCompliance::class);
    $rows = $definition->rows(['person_type' => 'employees', 'academic_year' => $year], null, null);
    $row = $rows->firstWhere('name', 'Emp5008 Last5008');

    expect($row['status'])->toBe('cleared');
    expect($row['passed'])->toBe('Yes');
});

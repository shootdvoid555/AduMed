<?php

use App\Models\ApeRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Support\AcademicYear;

function apeEmployee(int $number, array $attributes = []): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'Emp'.$number,
        'last_name' => sprintf('Last%03d', $number),
        'email' => "ape-employee{$number}@example.com",
        'password' => 'password',
        ...$attributes,
    ]);
}

function apeStudentAssistant(int $number, array $attributes = []): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Sa'.$number,
        'last_name' => sprintf('Last%03d', $number),
        'email' => "ape-student{$number}@example.com",
        'password' => 'password',
        'is_student_assistant' => true,
        'student_assistant_department' => 'Library',
        ...$attributes,
    ]);
}

function apeClear(string $column, int $number, string $status = ApeRecord::STATUS_CLEARED): ApeRecord
{
    return ApeRecord::create([
        $column => $number,
        'academic_year' => AcademicYear::current(),
        'status' => $status,
    ]);
}

it('paginates employees fifteen per page', function () {
    foreach (range(1, 20) as $n) {
        apeEmployee($n);
    }

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index'))
        ->assertInertia(fn ($page) => $page
            ->component('ClinicStaff/ApeCompliance/Index')
            ->has('records.data', 15)
            ->where('records.total', 20)
            ->where('records.last_page', 2));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['page' => 2]))
        ->assertInertia(fn ($page) => $page->has('records.data', 5));
});

it('switches between employees and student assistants and skips other students', function () {
    apeEmployee(1);
    apeStudentAssistant(100);
    apeStudentAssistant(101, ['is_student_assistant' => false]);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['tab' => 'student']))
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.id', 100)
            ->where('filters.tab', 'student'));
});

it('searches by name, id and department and keeps filters in the page links', function () {
    $department = Department::create(['name' => 'Registrar Office', 'is_active' => true]);
    foreach (range(1, 20) as $n) {
        apeEmployee($n, ['department_id' => $department->id]);
    }
    apeEmployee(500, ['first_name' => 'Zelda', 'middle_initial' => 'Q', 'last_name' => 'Unique']);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['search' => 'zelda q. unique']))
        ->assertInertia(fn ($page) => $page->has('records.data', 1)->where('records.data.0.id', 500));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['search' => '500']))
        ->assertInertia(fn ($page) => $page->has('records.data', 1));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['search' => 'registrar']))
        ->assertInertia(fn ($page) => $page
            ->where('records.total', 20)
            ->has('records.data', 15)
            ->where('records.next_page_url', fn ($url) => str_contains($url, 'search=registrar')));
});

it('filters by status, keeping pending and not started separate', function () {
    foreach (range(1, 5) as $n) {
        apeEmployee($n);
    }
    apeClear('employee_number', 1);
    apeClear('employee_number', 2, ApeRecord::STATUS_INCOMPLETE);
    apeClear('employee_number', 3, ApeRecord::STATUS_PENDING);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'cleared']))
        ->assertInertia(fn ($page) => $page->has('records.data', 1)->where('records.data.0.id', 1));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'pending']))
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.status', 'incomplete')
            ->where('records.data.1.status', 'pending'));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'not_started']))
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.status', 'not_started')
            ->where('records.data.1.status', 'not_started'));
});

it('ignores records from another academic year when filtering not started', function () {
    apeEmployee(1);
    ApeRecord::create(['employee_number' => 1, 'academic_year' => '2000-2001', 'status' => ApeRecord::STATUS_CLEARED]);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'not_started']))
        ->assertInertia(fn ($page) => $page->has('records.data', 1));
});

it('paginates the not started filter and keeps it in the page links', function () {
    foreach (range(1, 20) as $n) {
        apeEmployee($n);
    }
    apeClear('employee_number', 1);
    apeClear('employee_number', 2, ApeRecord::STATUS_PENDING);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'not_started']))
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 15)
            ->where('records.total', 18)
            ->where('records.next_page_url', fn ($url) => str_contains($url, 'status=not_started')));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'not_started', 'page' => 2]))
        ->assertInertia(fn ($page) => $page->has('records.data', 3));
});

it('keeps stats across the whole population regardless of tab, filters and page', function () {
    foreach (range(1, 20) as $n) {
        apeEmployee($n);
    }
    apeStudentAssistant(100);
    apeClear('employee_number', 1);
    apeClear('student_number', 100);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['tab' => 'student', 'status' => 'pending', 'search' => 'nomatch', 'page' => 2]))
        ->assertInertia(fn ($page) => $page->where('stats', ['total' => 21, 'cleared' => 2, 'pending' => 19]));
});

it('does not crash when an employee number exceeds 32-bit integer range', function () {
    // ape_records.employee_number was originally created as a 32-bit
    // unsignedInteger while employees.employee_number is a 64-bit
    // unsignedBigInteger. Real 10-digit employee numbers like this one
    // exceed 2,147,483,647 and used to blow up the per-page ApeRecord
    // lookup at the database level (Postgres: "value ... is out of range
    // for type integer"). SQLite doesn't enforce column width the way
    // Postgres does, so this test can't reproduce the original failure,
    // but it locks in the expectation and guards against a future
    // migration re-narrowing the column.
    apeEmployee(9900000001);
    apeClear('employee_number', 9900000001);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('records.data.0.id', 9900000001)
            ->where('records.data.0.status', 'cleared'));
});

it('rejects an invalid tab', function () {
    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['tab' => 'nope']))
        ->assertSessionHasErrors('tab');
});

it('shows a fallback label for an employee with no department assigned', function () {
    apeEmployee(1);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index'))
        ->assertInertia(fn ($page) => $page->where('records.data.0.department', 'Unassigned'));
});

it('does not crash when an employee is deleted along with its cleared ape record', function () {
    foreach (range(1, 20) as $n) {
        apeEmployee($n);
    }
    apeClear('employee_number', 1);

    // employee_number carries a cascadeOnDelete FK, so deleting the employee
    // takes the ape_record with it — this is the DB-level guarantee that
    // keeps the listing below from ever seeing a dangling reference.
    Employee::find(1)->delete();
    $this->assertDatabaseMissing('ape_records', ['employee_number' => 1]);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('records.total', 19));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['page' => 2]))
        ->assertOk();
});

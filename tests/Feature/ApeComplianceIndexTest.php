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

it('filters by status where pending includes people with no record', function () {
    apeEmployee(1);
    apeEmployee(2);
    apeEmployee(3);
    apeClear('employee_number', 1);
    apeClear('employee_number', 2, ApeRecord::STATUS_INCOMPLETE);

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'cleared']))
        ->assertInertia(fn ($page) => $page->has('records.data', 1)->where('records.data.0.id', 1));

    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['status' => 'pending']))
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.status', 'incomplete')
            ->where('records.data.1.status', 'not_started'));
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

it('rejects an invalid tab', function () {
    $this->actingAs(staffUser())
        ->get(route('ape.compliance.index', ['tab' => 'nope']))
        ->assertSessionHasErrors('tab');
});

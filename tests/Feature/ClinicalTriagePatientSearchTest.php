<?php

use App\Models\ClinicStaff;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function triageStaff(): User
{
    $user = User::create([
        'name' => 'Nurse Joy',
        'email' => 'nurse.joy@example.com',
        'password' => 'password',
    ]);

    ClinicStaff::create([
        'user_id' => $user->id,
        'role' => Role::NURSE,
        'is_active' => true,
    ]);

    return $user;
}

function triageStudent(int $number, string $firstName, string $lastName): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'password' => 'password',
        'college_id' => collegeId('College of Science'),
        'department' => 'Biology',
        'is_enrolled' => true,
    ]);
}

function triageEmployee(int $number, string $firstName, string $lastName): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'password' => 'password',
        'department_id' => departmentId('Registrar'),
    ]);
}

function suggest(User $staff, string $q)
{
    return test()->actingAs($staff)->getJson(route('clinical.patient.suggest', ['q' => $q]));
}

it('suggests patients by partial student number', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Reyes');
    triageStudent(20239999, 'Ben', 'Cruz');

    $response = suggest($staff, '1234');

    $response->assertOk();
    expect($response->json())->toHaveCount(1);
    expect($response->json('0.id'))->toBe(20231234);
    expect($response->json('0.name'))->toBe('Ana Reyes');
    expect($response->json('0.role'))->toBe('Student');
});

it('suggests patients by first name', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Anastasia', 'Reyes');
    triageStudent(20239999, 'Ben', 'Cruz');

    $response = suggest($staff, 'anas');

    $response->assertOk();
    expect($response->json())->toHaveCount(1);
    expect($response->json('0.id'))->toBe(20231234);
});

it('suggests patients by last name', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Reyes');
    triageStudent(20239999, 'Ben', 'Cruz');

    $response = suggest($staff, 'cru');

    $response->assertOk();
    expect($response->json())->toHaveCount(1);
    expect($response->json('0.id'))->toBe(20239999);
});

it('returns no suggestions for queries under two characters', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Reyes');

    suggest($staff, 'a')->assertOk()->assertExactJson([]);
    suggest($staff, '')->assertOk()->assertExactJson([]);
});

it('caps suggestions at ten results', function () {
    $staff = triageStaff();
    foreach (range(1, 14) as $i) {
        triageStudent(20230000 + $i, 'Student'.$i, 'Dela Cruz');
    }

    expect(suggest($staff, 'dela')->json())->toHaveCount(10);
});

it('suggests both students and employees', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Santos');
    triageEmployee(5551234, 'Mario', 'Santos');

    $response = suggest($staff, 'santos');

    $response->assertOk();
    expect(collect($response->json())->pluck('role')->sort()->values()->all())
        ->toBe(['Employee', 'Student']);
    expect(collect($response->json())->firstWhere('role', 'Employee'))
        ->toMatchArray(['id' => 5551234, 'name' => 'Mario Santos', 'department' => 'Registrar', 'college' => null]);
});

it('resolves a student who has no medical info row', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Reyes');

    expect(PatientMedicalInfo::where('student_number', 20231234)->exists())->toBeFalse();

    $response = test()->actingAs($staff)->getJson(route('clinical.patient.search', ['patient_id' => 20231234]));

    $response->assertOk();
    expect($response->json('id'))->toBe(20231234);
    expect($response->json('user.name'))->toBe('Ana Reyes');
    expect($response->json('role'))->toBe('Student');
    expect($response->json('college'))->toBe('College of Science');
});

it('still 404s for a number belonging to nobody', function () {
    $staff = triageStaff();

    test()->actingAs($staff)
        ->getJson(route('clinical.patient.search', ['patient_id' => 99999999]))
        ->assertNotFound();
});

/**
 * Postgres reads a bare `CAST(x AS CHAR)` as char(1) and truncates the number to
 * its first digit, so partial-number matching silently returns nothing. The test
 * suite runs on SQLite, where the same cast is unbounded — hence this guard on
 * the emitted SQL rather than on the result set.
 */
it('does not cast the patient number with a length-limited char type', function () {
    $staff = triageStaff();
    triageStudent(20231234, 'Ana', 'Reyes');

    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    suggest($staff, '1234')->assertOk();

    $castQueries = array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'CAST(')));

    expect($castQueries)->not->toBeEmpty();

    foreach ($castQueries as $sql) {
        expect($sql)->not->toContain('AS CHAR)');
    }
});

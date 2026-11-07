<?php

use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Program;
use App\Models\Student;
use App\Services\Reports\Definitions\ApeCompliance;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

function programId(string $name): int
{
    return Program::where('name', $name)->value('id');
}

function programRegistration(array $overrides = []): array
{
    return [
        'patient_type' => 'student',
        'student_number' => '202311150',
        'employee_number' => '',
        'first_name' => 'Pia',
        'last_name' => 'Reyes',
        'birthdate' => '2001-02-03',
        'email' => 'pia.reyes@example.com',
        ...$overrides,
    ];
}

function programStudent(array $attributes = []): Student
{
    return Student::create([
        'student_number' => 202311151, 'first_name' => 'Lia', 'last_name' => 'Tan',
        'email' => 'lia.tan@example.com', 'password' => 'password',
        ...$attributes,
    ]);
}

function programUpdatePayload(array $overrides = []): array
{
    return [
        'first_name' => 'Lia', 'last_name' => 'Tan', 'email' => 'lia.tan@example.com',
        'is_active' => true, 'is_athlete' => false, 'is_student_assistant' => false,
        ...$overrides,
    ];
}

it('lists the official programs under each college', function () {
    expect(Program::count())->toBe(71);

    $ccit = College::where('name', 'College of Computing and Information Technology')->first();
    expect($ccit->programs()->orderBy('name')->pluck('name')->all())->toBe([
        'Associate in Computer Technology (2-year course)',
        'BS Computer Science',
        'BS Computer Science and Information Engineering',
        'BS Information Systems',
        'BS Information Technology',
    ]);

    expect(College::where('name', 'College of Law')->first()->programs()->pluck('name')->all())->toBe(['Juris Doctor'])
        ->and(College::where('name', 'Graduate School')->first()->programs()->count())->toBe(25)
        ->and(College::where('name', 'College of Engineering')->first()->programs()->count())->toBe(12);
});

it('gives the registration form the programs with their colleges', function () {
    $this->actingAs(staffUser())->get(route('clinical.patients.register'))
        ->assertInertia(fn ($page) => $page->has('programs', 71)
            ->has('programs.0', fn ($p) => $p->hasAll(['id', 'college_id', 'name'])));
});

it('saves a student with a program of the selected college and keeps the name as display text', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), programRegistration([
            'college_id' => collegeId('College of Computing and Information Technology'),
            'program_id' => programId('BS Information Technology'),
        ]))
        ->assertSessionHasNoErrors();

    $student = Student::find(202311150);
    expect($student->program_id)->toBe(programId('BS Information Technology'))
        ->and($student->program)->toBe('BS Information Technology')
        ->and(PatientMedicalInfo::where('student_number', 202311150)->value('program'))->toBe('BS Information Technology');
});

it('rejects a program that belongs to another college', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), programRegistration([
            'college_id' => collegeId('College of Nursing'),
            'program_id' => programId('BS Information Technology'),
        ]))
        ->assertSessionHasErrors('program_id');

    expect(Student::find(202311150))->toBeNull();
});

it('rejects a program with no college and an unknown program', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), programRegistration(['program_id' => programId('BS Nursing')]))
        ->assertSessionHasErrors('program_id');

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), programRegistration([
            'college_id' => collegeId('College of Nursing'),
            'program_id' => 999999,
        ]))
        ->assertSessionHasErrors('program_id');
});

it('does not take free-text programs on registration', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), programRegistration([
            'college_id' => collegeId('College of Nursing'),
            'program' => 'Made Up Program',
        ]))
        ->assertSessionHasNoErrors();

    expect(Student::find(202311150)->program)->toBeNull();
});

it('updates a student program and rejects a mismatched college on edit', function () {
    programStudent(['college_id' => collegeId('College of Nursing')]);
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311151]);

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'college_id' => collegeId('College of Nursing'),
        'program_id' => programId('BS Nursing'),
    ]))->assertSessionHasNoErrors();
    expect(Student::find(202311151)->program)->toBe('BS Nursing');

    // Changing the college without changing the program is an invalid pair.
    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'college_id' => collegeId('College of Pharmacy'),
        'program_id' => programId('BS Nursing'),
    ]))->assertSessionHasErrors('program_id');
    expect(Student::find(202311151)->college_id)->toBe(collegeId('College of Nursing'));
});

it('keeps an unmatched legacy program on an unrelated edit, and clears it when asked', function () {
    programStudent(['college_id' => collegeId('College of Nursing'), 'program' => 'Nursing (old)']);
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311151]);

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'first_name' => 'Liana',
        'college_id' => collegeId('College of Nursing'),
        'program' => 'Nursing (old)',
    ]))->assertSessionHasNoErrors();
    expect(Student::find(202311151)->program)->toBe('Nursing (old)');

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'college_id' => collegeId('College of Nursing'),
        'program' => '',
    ]))->assertSessionHasNoErrors();
    expect(Student::find(202311151)->program)->toBeNull();
});

it('imports students only with an official program of their college', function () {
    $header = 'student_number,first_name,last_name,middle_initial,suffix,birthdate,email,college,department,program';
    $file = UploadedFile::fake()->createWithContent('students.csv', implode("\n", [
        $header,
        '202399001,A,One,,,2001-05-14,a1@example.com,College of Nursing,Nursing,BS Nursing',
        '202399002,B,Two,,,2001-05-14,b2@example.com,College of Nursing,Nursing,BS Information Technology',
        '202399003,C,Three,,,2001-05-14,c3@example.com,College of Nursing,Nursing,Not A Program',
        '202399004,D,Four,,,2001-05-14,d4@example.com,,,BS Nursing',
    ]));

    $this->actingAs(staffUser())->post(route('clinical.patients.import.students'), ['file' => $file]);

    expect(Student::find(202399001)->program_id)->toBe(programId('BS Nursing'))
        ->and(Student::find(202399002))->toBeNull()
        ->and(Student::find(202399003))->toBeNull()
        ->and(Student::find(202399004))->toBeNull();
});

it('backfills existing programs: matches, fills a missing college, and keeps the rest', function () {
    $migration = require database_path('migrations/2026_11_07_100000_create_programs_table_and_link_students.php');
    $migration->down();

    $nursing = collegeId('College of Nursing');
    $rows = [
        [1, 'BS Nursing', $nursing],
        [2, 'Bachelor of Science in Nursing', $nursing],
        [3, '  bs  nursing ', null],
        [4, 'BSIT', collegeId('College of Computing and Information Technology')],
        [5, 'BS Information Technology', $nursing],
        [6, 'Underwater Basket Weaving', $nursing],
        [7, null, $nursing],
    ];
    foreach ($rows as [$n, $program, $college]) {
        DB::table('students')->insert([
            'student_number' => 202400100 + $n, 'first_name' => 'S', 'last_name' => (string) $n,
            'password' => 'x', 'program' => $program, 'college_id' => $college,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $migration->up();

    $row = fn (int $n) => DB::table('students')->where('student_number', 202400100 + $n)->first();

    expect($row(1)->program)->toBe('BS Nursing')->and($row(1)->program_id)->not->toBeNull()
        ->and($row(2)->program)->toBe('BS Nursing')
        ->and($row(3)->program)->toBe('BS Nursing')
        ->and((int) $row(3)->college_id)->toBe($nursing)
        ->and($row(4)->program)->toBe('BS Information Technology')
        // Conflicts with the student's college: never silently changed or dropped.
        ->and($row(5)->program)->toBe('BS Information Technology')->and($row(5)->program_id)->toBeNull()
        ->and($row(6)->program)->toBe('Underwater Basket Weaving')->and($row(6)->program_id)->toBeNull()
        ->and($row(7)->program)->toBeNull()
        ->and(DB::table('students')->where('student_number', '>', 202400100)->count())->toBe(7);
});

it('carries the full official office masterlist, with no duplicates', function () {
    $active = Department::active()->pluck('name');

    expect($active)->toHaveCount(128)
        ->and($active->unique())->toHaveCount(128)
        ->and($active)->toContain('ACCOUNTING OFFICE', 'HRMDO', 'WAREHOUSE INVENTORY AND CONTROL SECTION', 'BIOLOGY LABORATORY', "REGISTRAR'S OFFICE")
        ->and($active)->toContain('SPACE TECHNOLOGIES AND APPLICATIONS RESEARCH LABORATORY');
});

it('lets a student assistant be assigned only an office from the masterlist', function () {
    programStudent(['college_id' => collegeId('College of Nursing')]);
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311151]);

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'is_student_assistant' => true,
        'student_assistant_department' => 'Somewhere Made Up',
    ]))->assertSessionHasErrors('student_assistant_department');

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'is_student_assistant' => true,
        'student_assistant_department' => 'VPAA OFFICE',
    ]))->assertSessionHasNoErrors();
    expect(Student::find(202311151)->student_assistant_department)->toBe('VPAA OFFICE');
});

it('keeps a legacy assigned office on an unrelated edit', function () {
    programStudent(['is_student_assistant' => true, 'student_assistant_department' => 'Old Library']);
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311151]);

    $this->actingAs(staffUser())->patch($route, programUpdatePayload([
        'first_name' => 'Liana',
        'is_student_assistant' => true,
        'student_assistant_department' => 'Old Library',
    ]))->assertSessionHasNoErrors();
});

it('uses the same office list for the APE report as for registration', function () {
    $official = Department::active()->orderBy('name')->pluck('name')->all();
    $definition = app(ApeCompliance::class);

    expect($definition->unitOptions('employees'))->toBe($official)
        ->and($definition->unitOptions('student_assistants'))->toBe($official);
});

it('lists a retired office an active employee still holds, so they can be filtered', function () {
    $retired = Department::create(['name' => 'Retired Office', 'is_active' => false]);
    Employee::create([
        'employee_number' => 2024000001, 'first_name' => 'E', 'last_name' => 'One',
        'email' => 'e1@example.com', 'password' => 'x', 'department_id' => $retired->id,
    ]);

    expect(app(ApeCompliance::class)->unitOptions('employees'))->toContain('Retired Office');
});

it('applies the office masterlist without losing employees: renames in place, merges duplicates, retires the rest', function () {
    $migration = require database_path('migrations/2026_11_07_100100_apply_official_office_masterlist_to_departments.php');

    DB::table('employees')->delete();
    DB::table('masterlist_aliases')->delete();
    DB::table('departments')->delete();
    $mk = fn (string $name) => DB::table('departments')->insertGetId(['name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $registrar = $mk('Registrar’s Office');
    $math = $mk('Mathematics Department');
    $physics = $mk('Physics Department');
    $oddOne = $mk('Some Local Committee');

    foreach ([[1, $registrar], [2, $math], [3, $physics], [4, $oddOne]] as [$n, $department]) {
        DB::table('employees')->insert([
            'employee_number' => 2025000000 + $n, 'first_name' => 'E', 'last_name' => (string) $n,
            'password' => 'x', 'department_id' => $department, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    DB::table('students')->insert([
        'student_number' => 202400900, 'first_name' => 'S', 'last_name' => 'A', 'password' => 'x',
        'is_student_assistant' => true, 'student_assistant_department' => 'Registrar’s Office',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration->up();

    $dept = fn (int $employee) => DB::table('employees')
        ->join('departments', 'departments.id', '=', 'employees.department_id')
        ->where('employee_number', 2025000000 + $employee)->first(['departments.name', 'departments.is_active']);

    expect($dept(1)->name)->toBe("REGISTRAR'S OFFICE")->and((int) $dept(1)->is_active)->toBe(1)
        ->and(DB::table('departments')->where('id', $registrar)->value('name'))->toBe("REGISTRAR'S OFFICE")
        ->and($dept(2)->name)->toBe('DEPARTMENT OF MATHEMATICS AND PHYSICS')
        ->and($dept(3)->name)->toBe('DEPARTMENT OF MATHEMATICS AND PHYSICS')
        ->and((int) $dept(3)->is_active)->toBe(1)
        ->and($dept(4)->name)->toBe('Some Local Committee')->and((int) $dept(4)->is_active)->toBe(0)
        ->and(DB::table('employees')->count())->toBe(4)
        ->and(DB::table('departments')->where('is_active', true)->count())->toBe(128)
        ->and(DB::table('students')->where('student_number', 202400900)->value('student_assistant_department'))->toBe("REGISTRAR'S OFFICE")
        ->and(DB::table('masterlist_aliases')->where('alias_name', 'Physics Department')->exists())->toBeTrue();
});

<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\OutbreakAnalyticsService;
use App\Support\PatientProfileSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

function deptRegistration(array $overrides = []): array
{
    return [
        'patient_type' => 'employee',
        'student_number' => '',
        'employee_number' => '2023111260',
        'first_name' => 'Nena',
        'last_name' => 'Cruz',
        'birthdate' => '1985-02-03',
        'email' => 'nena.cruz@example.com',
        ...$overrides,
    ];
}

function makeDeptEmployee(int $number, ?int $departmentId = null): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'First'.$number,
        'last_name' => 'Last'.$number,
        'email' => "employee{$number}@example.com",
        'password' => 'password',
        'department_id' => $departmentId,
    ]);
}

function deptCsvUpload(array $rows): UploadedFile
{
    $header = 'employee_number,first_name,last_name,middle_initial,suffix,birthdate,email,department';
    $lines = collect($rows)->map(fn (array $row) => implode(',', $row));

    return UploadedFile::fake()->createWithContent('employees.csv', $lines->prepend($header)->implode("\n"));
}

function deptCsvRow(int $number, ?string $department): array
{
    return [$number, 'Maria', 'Cruz', '', '', '1985-05-14', "maria{$number}@example.com", $department ?? ''];
}

it('offers exactly the 128 official offices, each once and all active', function () {
    // The older, differently worded names stay in the table but are retired
    // or merged into the official ones (see ProgramMasterlistTest).
    $names = Department::active()->orderBy('name')->pluck('name');

    expect($names)->toHaveCount(128)
        ->and($names->unique())->toHaveCount(128);
});

it('gives the registration form the active departments and nothing else', function () {
    Department::where('name', 'COLLEGE OF LAW')->update(['is_active' => false]);

    $this->actingAs(staffUser())->get(route('clinical.patients.register'))
        ->assertInertia(fn ($page) => $page
            ->has('departments', 127)
            ->where('departments', fn ($departments) => ! collect($departments)->contains('name', 'COLLEGE OF LAW')));
});

it('registers an employee with a chosen department', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), deptRegistration(['department_id' => departmentId('BUDGET OFFICE')]))
        ->assertSessionHasNoErrors();

    expect(Employee::findOrFail(2023111260)->department->name)->toBe('BUDGET OFFICE')
        ->and(PatientMedicalInfo::where('employee_number', 2023111260)->value('department'))->toBe('BUDGET OFFICE');
});

it('keeps the employee department optional', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), deptRegistration())
        ->assertSessionHasNoErrors();

    expect(Employee::findOrFail(2023111260)->department_id)->toBeNull();
});

it('rejects a department that is not a known id', function (mixed $value) {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), deptRegistration(['department_id' => $value]))
        ->assertSessionHasErrors('department_id');

    expect(Employee::find(2023111260))->toBeNull();
})->with([
    'free text' => 'Registrar',
    'an id that does not exist' => 99999,
]);

it('rejects a department that has been deactivated', function () {
    $department = Department::where('name', 'COLLEGE OF LAW')->firstOrFail();
    $department->update(['is_active' => false]);

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), deptRegistration(['department_id' => $department->id]))
        ->assertSessionHasErrors('department_id');
});

it('leaves a student academic department as free text and ignores a department id for students', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), deptRegistration([
            'patient_type' => 'student',
            'student_number' => '202311160',
            'employee_number' => '',
            'department' => 'Civil Engineering',
            'department_id' => departmentId('BUDGET OFFICE'),
        ]))
        ->assertSessionHasNoErrors();

    expect(Student::findOrFail(202311160)->department)->toBe('Civil Engineering');
});

it('lets staff change an employee department, and clear it', function () {
    $employee = makeDeptEmployee(2023000001, departmentId('COLLEGE OF LAW'));
    $payload = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com', 'is_active' => true];
    $route = route('patient.management.update', ['type' => 'employee', 'id' => 2023000001]);

    $this->actingAs(staffUser())->patch($route, [...$payload, 'department_id' => departmentId('PHYSICS LABORATORY')])
        ->assertSessionHasNoErrors();
    expect($employee->fresh()->department->name)->toBe('PHYSICS LABORATORY');

    $this->actingAs(staffUser())->patch($route, [...$payload, 'department_id' => null])->assertSessionHasNoErrors();
    expect($employee->fresh()->department_id)->toBeNull();
});

it('rejects an unknown department when staff edit an employee', function () {
    makeDeptEmployee(2023000001);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'employee', 'id' => 2023000001]), [
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com',
            'is_active' => true, 'department_id' => 'Registrar’s Office',
        ])
        ->assertSessionHasErrors('department_id');
});

it('lets an employee keep a retired department but not move to another retired one', function () {
    $law = Department::where('name', 'COLLEGE OF LAW')->firstOrFail();
    $physics = Department::where('name', 'PHYSICS LABORATORY')->firstOrFail();
    $employee = makeDeptEmployee(2023000001, $law->id);
    Department::whereIn('id', [$law->id, $physics->id])->update(['is_active' => false]);

    $payload = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com', 'is_active' => true];
    $route = route('patient.management.update', ['type' => 'employee', 'id' => 2023000001]);

    $this->actingAs(staffUser())->patch($route, [...$payload, 'department_id' => $law->id])->assertSessionHasNoErrors();
    $this->actingAs(staffUser())->patch($route, [...$payload, 'department_id' => $physics->id])->assertSessionHasErrors('department_id');

    expect($employee->fresh()->department_id)->toBe($law->id);
});

it('still offers a retired department in the Manage modal while an employee holds it', function () {
    $law = Department::where('name', 'COLLEGE OF LAW')->firstOrFail();
    makeDeptEmployee(2023000001, $law->id);
    $law->update(['is_active' => false]);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page->where('departments', fn ($departments) => collect($departments)->contains('name', 'COLLEGE OF LAW')));
});

it('shows the canonical department on the roster and filters by it', function () {
    makeDeptEmployee(2023000001, departmentId('BUDGET OFFICE'));
    makeDeptEmployee(2023000002, departmentId('PHYSICS LABORATORY'));
    makeDeptEmployee(2023000003);

    $page = fn (array $query = []) => $this->actingAs(staffUser())
        ->get(route('patient.management.index', $query))->viewData('page')['props'];

    $rows = collect($page()['patients']['data'])->keyBy('id');

    expect($rows[2023000001]['department'])->toBe('BUDGET OFFICE')
        ->and($rows[2023000001]['profile']['department_id'])->toBe(departmentId('BUDGET OFFICE'))
        ->and($rows[2023000003]['department'])->toBeNull()
        ->and(collect($page(['department' => 'BUDGET OFFICE'])['patients']['data'])->pluck('id')->all())->toBe([2023000001])
        ->and($page()['filterOptions']['departments'])->toBe(['BUDGET OFFICE', 'PHYSICS LABORATORY']);
});

it('offers the first-login form the active departments plus the one the employee holds', function () {
    $law = Department::where('name', 'COLLEGE OF LAW')->firstOrFail();
    $employee = makeDeptEmployee(2023000001, $law->id);
    $law->update(['is_active' => false]);

    $departments = collect(PatientProfileSetup::props($employee)['departments']);

    expect($departments)->toHaveCount(128)
        ->and($departments->contains('name', 'COLLEGE OF LAW'))->toBeTrue()
        ->and(PatientProfileSetup::props($employee)['profile']['department_id'])->toBe($law->id);
});

it('gives triage the canonical department name for an employee', function () {
    makeDeptEmployee(2023000001, departmentId('BUDGET OFFICE'));

    $this->actingAs(staffUser())->getJson(route('clinical.patient.suggest', ['q' => 'Last2023000001']))
        ->assertOk()
        ->assertJsonPath('0.department', 'BUDGET OFFICE');
});

it('imports employees by department name, ignoring case, and refuses names that are not departments', function () {
    $file = deptCsvUpload([
        deptCsvRow(2023111270, 'BUDGET OFFICE'),
        deptCsvRow(2023111271, 'BUDGET OFFICE'),
        deptCsvRow(2023111272, 'Cultural Affairs'),
        deptCsvRow(2023111273, null),
        deptCsvRow(2023111275, "registrar's office"),
    ]);

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.import.employees'), ['file' => $file])
        ->assertSessionHas('importResult', fn (array $result) => $result['created'] === 4
            && $result['skipped'] === 1
            && $result['errors'][0]['row'] === 4
            && $result['errors'][0]['errors'] === ['The department must be one of the existing departments.']);

    expect(Employee::find(2023111270)->department->name)->toBe('BUDGET OFFICE')
        ->and(Employee::find(2023111271)->department->name)->toBe('BUDGET OFFICE')
        ->and(Employee::find(2023111272))->toBeNull()
        ->and(Employee::find(2023111273)->department_id)->toBeNull()
        // The sheet reader flattens curly apostrophes; the canonical name keeps its own.
        ->and(Employee::find(2023111275)->department->name)->toBe("REGISTRAR'S OFFICE")
        ->and(Department::where('name', 'Cultural Affairs')->exists())->toBeFalse();
});

it('does not import into a deactivated department', function () {
    Department::where('name', 'COLLEGE OF LAW')->update(['is_active' => false]);

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.import.employees'), ['file' => deptCsvUpload([deptCsvRow(2023111274, 'COLLEGE OF LAW')])])
        ->assertSessionHas('importResult', fn (array $result) => $result['created'] === 0 && $result['skipped'] === 1);
});

it('ships an employee CSV template whose example row imports as written', function () {
    $csv = $this->actingAs(staffUser())->get(route('clinical.patients.import.employees.template'))->streamedContent();

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.import.employees'), ['file' => UploadedFile::fake()->createWithContent('employees.csv', $csv)])
        ->assertSessionHas('importResult', fn (array $result) => $result['created'] === 1 && $result['skipped'] === 0);
});

it('counts employee cases by canonical department name', function () {
    makeDeptEmployee(2023000001, departmentId('BUDGET OFFICE'));
    makeDeptEmployee(2023000002, departmentId('BUDGET OFFICE'));
    makeDeptEmployee(2023000003);

    foreach ([2023000001, 2023000002, 2023000003] as $number) {
        StudentAppointment::create(['employee_number' => $number, 'appointment_date' => now(), 'chief_complaint' => 'Fever', 'status' => 'completed']);
    }

    $rows = app(OutbreakAnalyticsService::class)->getCasesByAffiliation()->all();

    expect($rows)->toBe([['college' => null, 'department' => 'BUDGET OFFICE', 'case_count' => 2]]);
});

it('lists employees by department in the APE compliance report', function () {
    makeDeptEmployee(2023000001, departmentId('BUDGET OFFICE'));
    makeDeptEmployee(2023000002, departmentId('PHYSICS LABORATORY'));

    // Updated in reporting PR 1B: the report now defaults to the Students
    // view, with employees reached via person_type=employees and the unit
    // filter renamed from "college" to "unit" (unitOptions replaces colleges).
    $props = fn (array $query = []) => $this->actingAs(staffUser())
        ->get(route('reports.ape-compliance', ['person_type' => 'employees', ...$query]))->viewData('page')['props'];

    expect(collect($props()['rows'])->pluck('college')->sort()->values()->all())->toBe(['BUDGET OFFICE', 'PHYSICS LABORATORY'])
        ->and(collect($props(['unit' => 'BUDGET OFFICE'])['rows'])->pluck('college')->all())->toBe(['BUDGET OFFICE'])
        ->and(collect($props()['unitOptions'])->contains('BUDGET OFFICE'))->toBeTrue();
});

it('migrates free-text departments: matches case-insensitively and preserves the rest', function () {
    $migration = require database_path('migrations/2026_09_21_100000_create_departments_table_and_link_employees.php');
    $migration->down();

    foreach ([
        [1, 'Budget Office'],
        [2, 'BUDGET OFFICE'],
        [3, '  chemistry department  '],
        [4, 'Cultural Affairs Office'],
        [5, "Registrar's Office"],
        [6, null],
    ] as [$number, $department]) {
        DB::table('employees')->insert([
            'employee_number' => 2024000000 + $number, 'first_name' => 'E', 'last_name' => (string) $number,
            'password' => 'x', 'department' => $department, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $migration->up();

    $byNumber = fn (int $number) => DB::table('employees')
        ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
        ->where('employee_number', 2024000000 + $number)
        ->first(['departments.name as department', 'employees.legacy_department']);

    expect($byNumber(1)->department)->toBe('Budget Office')
        ->and($byNumber(2)->department)->toBe('Budget Office')
        ->and($byNumber(3)->department)->toBe('Chemistry Department')
        // Not confidently a canonical department: nothing assigned, text kept.
        ->and($byNumber(4)->department)->toBeNull()
        ->and($byNumber(4)->legacy_department)->toBe('Cultural Affairs Office')
        ->and($byNumber(5)->department)->toBeNull()
        ->and($byNumber(5)->legacy_department)->toBe("Registrar's Office")
        ->and($byNumber(6)->department)->toBeNull()
        ->and(DB::table('departments')->count())->toBe(92);
});

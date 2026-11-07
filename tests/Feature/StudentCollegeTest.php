<?php

use App\Models\College;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

function collegeRegistration(array $overrides = []): array
{
    return [
        'patient_type' => 'student',
        'student_number' => '202311140',
        'employee_number' => '',
        'first_name' => 'Nena',
        'last_name' => 'Cruz',
        'birthdate' => '2001-02-03',
        'email' => 'nena.cruz@example.com',
        ...$overrides,
    ];
}

function csvUpload(array $rows): UploadedFile
{
    $header = 'student_number,first_name,last_name,middle_initial,suffix,birthdate,email,college,department,program';
    $lines = collect($rows)->map(fn (array $row) => implode(',', $row));

    return UploadedFile::fake()->createWithContent('students.csv', $lines->prepend($header)->implode("\n"));
}

function csvRow(int $number, ?string $college): array
{
    return [$number, 'Juan', 'Cruz', '', '', '2001-05-14', "juan{$number}@example.com", $college ?? '', 'Civil Engineering', ''];
}

it('offers every canonical college, all active', function () {
    $names = College::active()->orderBy('name')->pluck('name')->all();

    expect($names)->toBe([
        'College of Architecture',
        'College of Business Administration',
        'College of Computing and Information Technology',
        'College of Education and Liberal Arts',
        'College of Engineering',
        'College of Law',
        'College of Nursing',
        'College of Pharmacy',
        'College of Science',
        'Graduate School',
        'St. Vincent School of Theology',
    ]);
});

it('gives the registration form the active colleges and nothing else', function () {
    College::where('name', 'College of Law')->update(['is_active' => false]);

    $this->actingAs(staffUser())->get(route('clinical.patients.register'))
        ->assertInertia(fn ($page) => $page
            ->has('colleges', 10)
            ->where('colleges', fn ($colleges) => ! collect($colleges)->contains('name', 'College of Law')));
});

it('registers a student with a chosen college', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), collegeRegistration(['college_id' => collegeId('College of Nursing')]))
        ->assertSessionHasNoErrors();

    expect(Student::findOrFail(202311140)->college->name)->toBe('College of Nursing');
});

it('keeps college optional', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), collegeRegistration())
        ->assertSessionHasNoErrors();

    expect(Student::findOrFail(202311140)->college_id)->toBeNull();
});

it('rejects a college that is not a known id', function (mixed $value) {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), collegeRegistration(['college_id' => $value]))
        ->assertSessionHasErrors('college_id');

    expect(Student::find(202311140))->toBeNull();
})->with([
    'free text' => 'CCIT',
    'an id that does not exist' => 99999,
]);

it('rejects a college that has been deactivated', function () {
    $law = College::where('name', 'College of Law')->firstOrFail();
    $law->update(['is_active' => false]);

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), collegeRegistration(['college_id' => $law->id]))
        ->assertSessionHasErrors('college_id');
});

it('does not require a college for an employee', function () {
    $this->actingAs(staffUser())
        ->post(route('clinical.patients.store'), collegeRegistration([
            'patient_type' => 'employee',
            'student_number' => '',
            'employee_number' => '2023111254',
            'department' => 'Registrar',
        ]))
        ->assertSessionHasNoErrors();

    expect(Employee::find(2023111254))->not->toBeNull();
});

it('lets staff change a student college, and clear it', function () {
    $student = Student::create([
        'student_number' => 202311141, 'first_name' => 'A', 'last_name' => 'B',
        'email' => 'ab@example.com', 'password' => 'password', 'college_id' => collegeId('College of Law'),
    ]);
    $payload = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com', 'is_active' => true];
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311141]);

    $this->actingAs(staffUser())->patch($route, [...$payload, 'college_id' => collegeId('College of Pharmacy')])
        ->assertSessionHasNoErrors();
    expect($student->fresh()->college->name)->toBe('College of Pharmacy');

    $this->actingAs(staffUser())->patch($route, [...$payload, 'college_id' => null])->assertSessionHasNoErrors();
    expect($student->fresh()->college_id)->toBeNull();
});

it('rejects an unknown college when staff edit a student', function () {
    Student::create([
        'student_number' => 202311141, 'first_name' => 'A', 'last_name' => 'B',
        'email' => 'ab@example.com', 'password' => 'password',
    ]);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202311141]), [
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com',
            'is_active' => true, 'college_id' => 'College of Engineering',
        ])
        ->assertSessionHasErrors('college_id');
});

it('lets a student keep a retired college but not move to another retired one', function () {
    $law = College::where('name', 'College of Law')->firstOrFail();
    $pharmacy = College::where('name', 'College of Pharmacy')->firstOrFail();
    $student = Student::create([
        'student_number' => 202311141, 'first_name' => 'A', 'last_name' => 'B',
        'email' => 'ab@example.com', 'password' => 'password', 'college_id' => $law->id,
    ]);
    College::whereIn('id', [$law->id, $pharmacy->id])->update(['is_active' => false]);

    $payload = ['first_name' => 'A', 'last_name' => 'B', 'email' => 'ab@example.com', 'is_active' => true];
    $route = route('patient.management.update', ['type' => 'student', 'id' => 202311141]);

    $this->actingAs(staffUser())->patch($route, [...$payload, 'college_id' => $law->id])->assertSessionHasNoErrors();
    $this->actingAs(staffUser())->patch($route, [...$payload, 'college_id' => $pharmacy->id])->assertSessionHasErrors('college_id');

    expect($student->fresh()->college_id)->toBe($law->id);
});

it('still lists a retired college in the filter while a student holds it', function () {
    $law = College::where('name', 'College of Law')->firstOrFail();
    Student::create([
        'student_number' => 202311141, 'first_name' => 'A', 'last_name' => 'B',
        'email' => 'ab@example.com', 'password' => 'password', 'college_id' => $law->id,
    ]);
    $law->update(['is_active' => false]);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page->where('filterOptions.colleges', fn ($colleges) => collect($colleges)->contains('name', 'College of Law')));
});

it('imports students by college name, ignoring case, and refuses names that are not colleges', function () {
    $file = csvUpload([
        csvRow(202311150, 'College of Engineering'),
        csvRow(202311151, 'COLLEGE OF NURSING'),
        csvRow(202311152, 'CCIT'),
        csvRow(202311153, null),
    ]);

    $this->actingAs(staffUser())
        ->post(route('clinical.patients.import.students'), ['file' => $file])
        ->assertSessionHas('importResult', fn (array $result) => $result['created'] === 3
            && $result['skipped'] === 1
            && $result['errors'][0]['row'] === 4);

    expect(Student::find(202311150)->college->name)->toBe('College of Engineering')
        ->and(Student::find(202311151)->college->name)->toBe('College of Nursing')
        ->and(Student::find(202311152))->toBeNull()
        ->and(Student::find(202311153)->college_id)->toBeNull()
        ->and(College::count())->toBe(11);
});

it('shows the college name on the patient roster', function () {
    Student::create([
        'student_number' => 202311141, 'first_name' => 'A', 'last_name' => 'B',
        'email' => 'ab@example.com', 'password' => 'password', 'college_id' => collegeId('College of Law'),
    ]);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page
            ->where('patients.data.0.college', 'College of Law')
            ->where('patients.data.0.profile.college_id', collegeId('College of Law')));
});

it('migrates free-text colleges: matches case-insensitively and preserves the rest', function () {
    // Programs reference colleges, so they go first.
    (require database_path('migrations/2026_11_07_100000_create_programs_table_and_link_students.php'))->down();

    $migration = require database_path('migrations/2026_09_21_000001_create_colleges_table_and_link_students.php');
    $migration->down();

    foreach ([
        [1, 'College of Computing and Information Technology'],
        [2, 'COLLEGE OF COMPUTING AND INFORMATION TECHNOLOGY'],
        [3, '  college of engineering  '],
        [4, 'College of Medicine'],
        [5, 'CCIT'],
        [6, null],
    ] as [$number, $college]) {
        DB::table('students')->insert([
            'student_number' => 202400000 + $number, 'first_name' => 'S', 'last_name' => (string) $number,
            'password' => 'x', 'college' => $college, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $migration->up();

    $byNumber = fn (int $number) => DB::table('students')
        ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
        ->where('student_number', 202400000 + $number)
        ->first(['colleges.name as college', 'students.legacy_college']);

    expect($byNumber(1)->college)->toBe('College of Computing and Information Technology')
        ->and($byNumber(2)->college)->toBe('College of Computing and Information Technology')
        ->and($byNumber(3)->college)->toBe('College of Engineering')
        // Not confidently a canonical college: nothing assigned, text kept.
        ->and($byNumber(4)->college)->toBeNull()
        ->and($byNumber(4)->legacy_college)->toBe('College of Medicine')
        ->and($byNumber(5)->college)->toBeNull()
        ->and($byNumber(5)->legacy_college)->toBe('CCIT')
        ->and($byNumber(6)->college)->toBeNull()
        ->and(DB::table('colleges')->count())->toBe(11);
});

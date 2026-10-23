<?php

use App\Models\Employee;
use App\Models\Student;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

function pmStudent(int $number, array $attributes = []): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'First'.$number,
        'last_name' => 'Last'.$number,
        'email' => "student{$number}@example.com",
        'password' => 'password',
        ...$attributes,
    ]);
}

function pmEmployee(int $number, array $attributes = []): Employee
{
    return Employee::create([
        'employee_number' => $number,
        'first_name' => 'First'.$number,
        'last_name' => 'Last'.$number,
        'email' => "employee{$number}@example.com",
        'password' => 'password',
        ...$attributes,
    ]);
}

function pmProfile(array $overrides = []): array
{
    return [
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => '09171234567',
        'is_active' => true,
        ...$overrides,
    ];
}

it('paginates twelve patients per page across students and employees', function () {
    foreach (range(1, 8) as $i) {
        pmStudent(202300000 + $i);
    }
    foreach (range(1, 7) as $i) {
        pmEmployee(2023000000 + $i);
    }

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page
            ->component('ClinicStaff/PatientManagement/Index')
            ->has('patients.data', 12)
            ->where('patients.total', 15));

    $this->actingAs(staffUser())->get(route('patient.management.index', ['page' => 2]))
        ->assertInertia(fn ($page) => $page->has('patients.data', 3));
});

it('exposes college for students and null for employees', function () {
    pmStudent(202300001, ['last_name' => 'Aaa', 'college_id' => collegeId('College of Engineering')]);
    pmEmployee(2023000001, ['last_name' => 'Zzz', 'department_id' => departmentId('Registrar')]);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page
            ->where('patients.data.0.college', 'College of Engineering')
            ->where('patients.data.1.college', null)
            ->where('filterOptions.colleges', fn ($colleges) => collect($colleges)->contains('name', 'College of Engineering'))
            ->where('filterOptions.departments', ['Registrar']));
});

it('skips a roster row whose account was removed between the roster and hydration queries, without 500ing', function () {
    pmStudent(202300001, ['last_name' => 'Aaa']);
    $toRemove = pmStudent(202300002, ['last_name' => 'Bbb']);
    pmEmployee(2023000001, ['last_name' => 'Ccc']);

    // Simulates the race the fix guards against: the roster snapshot query
    // (the `union` subquery) still sees the row, but by the time the
    // Student::whereIn(...) hydration query runs, the account is gone.
    // paginate() runs a count query and the roster select, both containing
    // "union" — only remove the account after the second (the roster rows
    // themselves), so the row is still in the paginated roster but missing
    // from the Student::whereIn(...) hydration that follows.
    $unionQueriesSeen = 0;
    DB::listen(function ($query) use (&$unionQueriesSeen, $toRemove) {
        if (str_contains($query->sql, 'union') && ++$unionQueriesSeen === 2) {
            DB::table('students')->where('student_number', $toRemove->student_number)->delete();
        }
    });

    Log::spy();

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('patients.data', 2)
            ->where('patients.total', 3)
            ->where('patients.data.0.id', 202300001)
            ->where('patients.data.1.id', 2023000001));

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn ($message, $context) => $context['type'] === 'student' && $context['id'] === 202300002);
});

it('renders valid encrypted email and phone normally', function () {
    pmStudent(202300001, ['phone' => '09171234567']);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page
            ->where('patients.data.0.email', 'student202300001@example.com')
            ->where('patients.data.0.profile.email', 'student202300001@example.com')
            ->where('patients.data.0.profile.phone', '09171234567'));
});

it('keeps a patient visible with email unavailable when its ciphertext is invalid, and logs a sanitized warning', function () {
    $student = pmStudent(202300001);
    DB::table('students')->where('student_number', $student->student_number)->update(['email' => 'not-valid-ciphertext']);

    Log::spy();

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('patients.data', 1)
            ->where('patients.data.0.id', 202300001)
            ->where('patients.data.0.email', null)
            ->where('patients.data.0.profile.email', null));

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn ($message, $context) => $context['patient_type'] === 'student'
            && $context['patient_id'] === 202300001
            && $context['field'] === 'email');
});

it('keeps a patient visible with phone unavailable when its ciphertext is invalid, and logs a sanitized warning', function () {
    $employee = pmEmployee(2023000001);
    DB::table('employees')->where('employee_number', $employee->employee_number)->update(['phone' => 'not-valid-ciphertext']);

    Log::spy();

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('patients.data', 1)
            ->where('patients.data.0.id', 2023000001)
            ->where('patients.data.0.profile.phone', null));

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn ($message, $context) => $context['patient_type'] === 'employee'
            && $context['patient_id'] === 2023000001
            && $context['field'] === 'phone');
});

it('keeps valid patients visible on a page that also contains a record with corrupt ciphertext', function () {
    pmStudent(202300001, ['last_name' => 'Aaa']);
    $corrupt = pmStudent(202300002, ['last_name' => 'Bbb']);
    pmEmployee(2023000001, ['last_name' => 'Ccc']);
    DB::table('students')->where('student_number', $corrupt->student_number)->update(['email' => 'not-valid-ciphertext']);

    $this->actingAs(staffUser())->get(route('patient.management.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('patients.data', 3)
            ->where('patients.total', 3)
            ->where('patients.data.0.email', 'student202300001@example.com')
            ->where('patients.data.1.email', null)
            ->where('patients.data.2.email', 'employee2023000001@example.com'));
});

it('returns a null profile email/phone instead of throwing when PatientProfileSetup::props() is used directly', function () {
    $student = pmStudent(202300001, ['phone' => '09171234567']);
    DB::table('students')->where('student_number', $student->student_number)->update(['email' => 'not-valid-ciphertext']);

    $props = App\Support\PatientProfileSetup::props($student->fresh());

    expect($props['profile']['email'])->toBeNull()
        ->and($props['profile']['phone'])->toBe('09171234567');
});

it('filters by type, department and college, combined', function () {
    pmStudent(202300001, ['college_id' => collegeId('College of Engineering'), 'department' => 'Civil']);
    pmStudent(202300002, ['college_id' => collegeId('College of Nursing'), 'department' => 'Civil']);
    pmStudent(202300003, ['college_id' => collegeId('College of Engineering'), 'department' => 'Mechanical']);
    pmEmployee(2023000001, ['department_id' => departmentId('Civil')]);

    $ids = fn (array $query) => collect(
        $this->actingAs(staffUser())->get(route('patient.management.index', $query))
            ->viewData('page')['props']['patients']['data']
    )->pluck('id')->sort()->values()->all();

    expect($ids(['type' => 'employee']))->toBe([2023000001])
        ->and($ids(['department' => 'Civil']))->toBe([202300001, 202300002, 2023000001])
        ->and($ids(['college_id' => collegeId('College of Engineering')]))->toBe([202300001, 202300003])
        ->and($ids(['type' => 'student', 'college_id' => collegeId('College of Engineering'), 'department' => 'Civil']))->toBe([202300001]);
});

it('keeps filters when moving between pages', function () {
    foreach (range(1, 14) as $i) {
        pmStudent(202300000 + $i, ['college_id' => collegeId('College of Engineering')]);
    }
    pmStudent(202399999, ['college_id' => collegeId('College of Nursing')]);

    $this->actingAs(staffUser())->get(route('patient.management.index', ['college_id' => collegeId('College of Engineering')]))
        ->assertInertia(fn ($page) => $page
            ->has('patients.data', 12)
            ->where('patients.total', 14)
            ->where('patients.next_page_url', fn ($url) => str_contains($url, 'college_id='.collegeId('College of Engineering'))));

    $this->actingAs(staffUser())->get(route('patient.management.index', ['college_id' => collegeId('College of Engineering'), 'page' => 2]))
        ->assertInertia(fn ($page) => $page->has('patients.data', 2));
});

it('sorts by name, registration and update time', function () {
    $b = pmStudent(202300002, ['last_name' => 'Bravo', 'first_name' => 'B']);
    $a = pmStudent(202300001, ['last_name' => 'alpha', 'first_name' => 'A']);
    $c = pmEmployee(2023000003, ['last_name' => 'Charlie', 'first_name' => 'C']);

    $b->forceFill(['created_at' => now()->subDays(3), 'updated_at' => now()->subDay()])->saveQuietly();
    $a->forceFill(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(3)])->saveQuietly();
    $c->forceFill(['created_at' => now()->subDay(), 'updated_at' => now()->subDays(2)])->saveQuietly();

    $order = fn (string $sort) => collect(
        $this->actingAs(staffUser())->get(route('patient.management.index', ['sort' => $sort]))
            ->viewData('page')['props']['patients']['data']
    )->pluck('id')->all();

    expect($order('name_asc'))->toBe([202300001, 202300002, 2023000003])
        ->and($order('name_desc'))->toBe([2023000003, 202300002, 202300001])
        ->and($order('registered_desc'))->toBe([2023000003, 202300001, 202300002])
        ->and($order('registered_asc'))->toBe([202300002, 202300001, 2023000003])
        ->and($order('updated_desc'))->toBe([202300002, 2023000003, 202300001])
        ->and($order('updated_asc'))->toBe([202300001, 2023000003, 202300002]);
});

it('searches by name, number and email and rejects unknown sorts', function () {
    pmStudent(202300001, ['first_name' => 'Maria', 'last_name' => 'Santos']);
    pmEmployee(2023000002, ['email' => 'clinic.person@example.com']);

    $this->actingAs(staffUser())->get(route('patient.management.index', ['search' => 'maria san']))
        ->assertInertia(fn ($page) => $page->has('patients.data', 1)->where('patients.data.0.id', 202300001));
    $this->actingAs(staffUser())->get(route('patient.management.index', ['search' => '2023000002']))
        ->assertInertia(fn ($page) => $page->has('patients.data', 1));

    // email is encrypted at rest, so only an exact match (via a keyed hash)
    // is possible — a complete address still finds its patient, but a
    // partial one, which used to do a substring match, no longer can.
    $this->actingAs(staffUser())->get(route('patient.management.index', ['search' => 'clinic.person@example.com']))
        ->assertInertia(fn ($page) => $page->has('patients.data', 1));
    $this->actingAs(staffUser())->get(route('patient.management.index', ['search' => 'clinic.person']))
        ->assertInertia(fn ($page) => $page->has('patients.data', 0));

    $this->actingAs(staffUser())->get(route('patient.management.index', ['sort' => 'password']))
        ->assertSessionHasErrors('sort');
});

it('updates a student profile and status', function () {
    $student = pmStudent(202300001, ['is_active' => true]);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), pmProfile([
            'is_active' => false,
            'college_id' => collegeId('College of Engineering'),
            'department' => 'Civil',
            'program' => 'BS Civil Engineering',
            'is_athlete' => true,
            'sport' => 'Basketball',
            'email' => 'JUAN@Example.com',
        ]))
        ->assertSessionHasNoErrors();

    $student->refresh();
    expect($student->first_name)->toBe('Juan')
        ->and($student->email)->toBe('juan@example.com')
        ->and($student->is_active)->toBeFalse()
        ->and($student->college->name)->toBe('College of Engineering')
        ->and($student->program)->toBe('BS Civil Engineering')
        ->and($student->is_athlete)->toBeTrue()
        ->and($student->sport)->toBe('Basketball');
});

it('updates an employee profile and department', function () {
    $employee = pmEmployee(2023000001);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'employee', 'id' => 2023000001]), pmProfile([
            'department_id' => departmentId('Registrar'),
            'email' => 'emp@example.com',
        ]))
        ->assertSessionHasNoErrors();

    expect($employee->fresh()->department->name)->toBe('Registrar')
        ->and($employee->fresh()->last_name)->toBe('Dela Cruz');
});

it('rejects an email already used by another patient and a sport-less athlete', function () {
    pmStudent(202300001);
    pmEmployee(2023000001, ['email' => 'taken@example.com']);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), pmProfile([
            'email' => 'taken@example.com',
            'is_athlete' => true,
        ]))
        ->assertSessionHasErrors(['email', 'sport']);

    // Keeping its own email is not a conflict.
    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), pmProfile([
            'email' => 'student202300001@example.com',
        ]))
        ->assertSessionHasNoErrors();
});

it('404s for an unknown patient type or id', function () {
    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'visitor', 'id' => 1]), pmProfile())
        ->assertNotFound();
    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 1]), [])
        ->assertNotFound();
});

it('lets staff set a patient password directly without any email', function () {
    Notification::fake();
    $student = pmStudent(202300001, ['must_change_password' => false]);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'password-reset');

    $student->refresh();
    expect(Hash::check('N3w-Str0ng-Pass!', $student->password))->toBeTrue()
        ->and($student->password)->not->toBe('N3w-Str0ng-Pass!')
        ->and($student->must_change_password)->toBeFalse();
    Notification::assertNothingSent();
});

it('enforces password requirements on the direct change', function (array $payload) {
    $employee = pmEmployee(2023000001);
    $before = $employee->password;

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'employee', 'id' => 2023000001]), $payload)
        ->assertSessionHasErrors('password');

    expect($employee->fresh()->password)->toBe($before);
})->with([
    'too short' => [['password' => 'short', 'password_confirmation' => 'short']],
    'mismatch' => [['password' => 'N3w-Str0ng-Pass!', 'password_confirmation' => 'different-one']],
    'missing' => [[]],
]);

it('requires the patient management permission', function () {
    pmStudent(202300001);
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->permissionOverrides()->create(['permission_key' => 'patient_management', 'granted' => false]);

    $this->actingAs($nurse->fresh())->get(route('patient.management.index'))->assertForbidden();
    $this->actingAs($nurse->fresh())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])->assertForbidden();
});

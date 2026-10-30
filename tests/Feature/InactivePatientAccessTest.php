<?php

use App\Models\Employee;
use App\Models\Student;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

function ipaStudent(array $attributes = []): Student
{
    return Student::query()->create([
        'student_number' => 202604001,
        'first_name' => 'Ina',
        'last_name' => 'Student',
        'email' => 'ina.student@example.com',
        'password' => Hash::make('patient-password'),
        ...$attributes,
    ]);
}

function ipaEmployee(array $attributes = []): Employee
{
    return Employee::query()->create([
        'employee_number' => 2026040001,
        'first_name' => 'Ina',
        'last_name' => 'Employee',
        'email' => 'ina.employee@example.com',
        'password' => Hash::make('patient-password'),
        ...$attributes,
    ]);
}

function ipaPatient(string $guard, array $attributes = []): Student|Employee
{
    return $guard === 'student' ? ipaStudent($attributes) : ipaEmployee($attributes);
}

function ipaNumber(Student|Employee $patient): int
{
    return $patient instanceof Student ? $patient->student_number : $patient->employee_number;
}

function ipaDeactivate(Student|Employee $patient): void
{
    $patient->forceFill(['is_active' => false])->save();
}

it('lets an active patient log in', function (string $guard) {
    $patient = ipaPatient($guard);

    $this->post('/patient/login', ['id_number' => ipaNumber($patient), 'password' => 'patient-password']);

    $this->assertAuthenticatedAs($patient, $guard);
})->with(['student', 'employee']);

it('rejects a deactivated patient with the same error as a bad password', function (string $guard) {
    $patient = ipaPatient($guard, ['is_active' => false]);

    $this->from('/patient/login')
        ->post('/patient/login', ['id_number' => ipaNumber($patient), 'password' => 'patient-password'])
        ->assertSessionHasErrors(['id_number' => trans('auth.failed')]);

    $this->assertGuest($guard);
})->with(['student', 'employee']);

it('still lets an active student who is not enrolled log in', function () {
    $student = ipaStudent(['is_enrolled' => false]);

    $this->post('/patient/login', ['id_number' => $student->student_number, 'password' => 'patient-password']);

    $this->assertAuthenticatedAs($student, 'student');
});

it('signs out an existing session once the patient is deactivated', function (string $guard) {
    $patient = ipaPatient($guard);
    $this->actingAs($patient, $guard);

    $this->get(route($guard.'.profile.complete'))->assertOk();

    ipaDeactivate($patient);

    $this->get(route($guard.'.profile.complete'))->assertRedirect(route('patient.login'));
    $this->assertGuest($guard);
})->with(['student', 'employee']);

it('answers a JSON request from a deactivated patient session with 401', function (string $guard) {
    $patient = ipaPatient($guard);
    $this->actingAs($patient, $guard);
    ipaDeactivate($patient);

    $this->getJson(route($guard.'.clinic-traffic'))->assertUnauthorized();
    $this->assertGuest($guard);
})->with(['student', 'employee']);

it('leaves staff sessions alone', function () {
    $staff = staffUser(Role::NURSE);
    ipaStudent(['is_active' => false]);

    $this->post('/login', ['email' => $staff->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($staff, 'web');

    $this->get(route('profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($staff, 'web');
});

it('keeps a staff login sharing the session when a patient guard is ended', function () {
    $staff = staffUser(Role::NURSE);
    $student = ipaStudent();
    $this->actingAs($staff, 'web')->actingAs($student, 'student');
    ipaDeactivate($student);

    $this->get(route('profile.edit'))->assertRedirect(route('patient.login'));

    $this->assertGuest('student');
    $this->assertAuthenticatedAs($staff, 'web');
});

it('refuses an activation link for a deactivated patient', function (string $guard) {
    $patient = ipaPatient($guard, ['must_change_password' => true, 'is_active' => false]);
    $url = URL::temporarySignedRoute('patient.activate', now()->addDays(7), ['type' => $guard, 'id' => $patient->getKey()]);

    $this->get($url)->assertRedirect(route('patient.login'));
    $this->post($url, [
        'first_name' => 'Ina',
        'last_name' => 'Patient',
        'birthdate' => '2001-02-03',
        'email' => 'ina.new@example.com',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
        'verified' => true,
        'privacy_consent' => true,
    ])->assertRedirect(route('patient.login'));

    $this->assertGuest($guard);
    expect(Hash::check('patient-password', $patient->fresh()->password))->toBeTrue()
        ->and($patient->fresh()->must_change_password)->toBeTrue();
})->with(['student', 'employee']);

it('bounces a deactivated patient off staff login once, without a loop', function () {
    $student = ipaStudent();
    $this->actingAs($student, 'student');
    ipaDeactivate($student);

    $this->get('/login')->assertRedirect(route('patient.login'));
    $this->get('/patient/login')->assertOk();

    $this->assertGuest('student');
});

it('treats a session for a deleted patient as a guest', function () {
    $student = ipaStudent();
    $key = Auth::guard('student')->getName();
    $student->delete();

    // Session-only login, so the guard really looks the row up.
    $this->withSession([$key => 202604001])
        ->get(route('student.home'))
        ->assertRedirect(route('patient.login'));

    $this->assertGuest('student');
});

it('destroys the old stored session when a shared staff session drops the patient', function () {
    config(['session.driver' => 'database']);
    $staff = staffUser(Role::NURSE);
    $student = ipaStudent();
    ipaDeactivate($student);

    $session = app('session')->driver('database');
    $session->start();
    $session->put([
        Auth::guard('web')->getName() => $staff->id,
        Auth::guard('student')->getName() => $student->student_number,
    ]);
    $session->save();
    $oldId = $session->getId();
    expect(DB::table('sessions')->where('id', $oldId)->exists())->toBeTrue();

    $this->withCookie(config('session.cookie'), $oldId)
        ->get(route('profile.edit'))
        ->assertRedirect(route('patient.login'));

    expect(DB::table('sessions')->where('id', $oldId)->exists())->toBeFalse();
    $this->assertGuest('student');
    $this->assertAuthenticatedAs($staff, 'web');
});

it('drops a staff login when a patient activates in the same browser', function () {
    $staff = staffUser(Role::NURSE);
    $student = ipaStudent(['must_change_password' => true]);
    $url = URL::temporarySignedRoute('patient.activate', now()->addDays(7), ['type' => 'student', 'id' => $student->getKey()]);

    $this->actingAs($staff, 'web')
        ->post($url, [
            'first_name' => 'Ina',
            'last_name' => 'Student',
            'birthdate' => '2001-02-03',
            'email' => 'ina.student@example.com',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
            'verified' => true,
            'privacy_consent' => true,
        ])
        ->assertRedirect(route('student.home'));

    $this->assertGuest('web');
    $this->assertAuthenticatedAs($student, 'student');
});

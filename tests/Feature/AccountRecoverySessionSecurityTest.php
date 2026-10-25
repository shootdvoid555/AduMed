<?php

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Services\PatientPasswordReset\PatientPasswordResetCodeService;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function securityStudent(int $number = 202609000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Secure',
        'last_name' => 'Student',
        'email' => "secure{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('old-password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
    ]);
}

function securityEmployee(int $number = 2026090001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Secure',
        'last_name' => 'Employee',
        'email' => "secure{$number}@example.com",
        'phone' => '09171234568',
        'password' => Hash::make('old-password'),
        'birthdate' => '1990-01-01',
        'department_id' => departmentId('Registrar'),
    ]);
}

/**
 * Signs in for real on a "first device" (through the login endpoint, so the
 * session holds an actual login, not just an in-memory actingAs user) and
 * returns that session's contents — the shape of a stolen or forgotten
 * session a test can present again after the password changed elsewhere.
 *
 * @return array<string, mixed>
 */
function captureSession($test, $user, string $guard, string $url): array
{
    if ($guard === 'web') {
        $test->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    } else {
        $test->post(route('patient.login.store'), ['id_number' => $user->getKey(), 'password' => 'old-password'])
            ->assertSessionHasNoErrors();
    }

    $test->get($url)->assertOk();

    return session()->all();
}

/** Drops this test client's auth and session, then replays an old session. */
function replaySession($test, array $session)
{
    app('auth')->forgetGuards();
    $test->flushSession();

    return $test->withSession($session);
}

function issuedCode(Student|Employee $patient): string
{
    $code = null;

    Notification::assertSentTo($patient, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    return $code;
}

// --- A. Email changes need the current password ----------------------------

it('refuses an email change without the current password', function () {
    $student = securityStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', ['email' => 'attacker@example.com', 'phone' => '09171234567'])
        ->assertSessionHasErrors('current_password');

    expect($student->refresh()->email)->toBe('secure202609000@example.com');
});

it('refuses an email change with a wrong current password', function () {
    $student = securityStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => 'attacker@example.com',
            'phone' => '09171234567',
            'current_password' => 'not-my-password',
        ])
        ->assertSessionHasErrors('current_password');

    expect($student->refresh()->email)->toBe('secure202609000@example.com');
});

it('changes the email when the current password is confirmed', function (string $guard) {
    $patient = $guard === 'student' ? securityStudent() : securityEmployee();

    $this->actingAs($patient, $guard)
        ->patch("/{$guard}/account", [
            'email' => 'new-address@example.com',
            'phone' => $patient->phone,
            'current_password' => 'old-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route("{$guard}.account.edit"));

    expect($patient->refresh()->email)->toBe('new-address@example.com');
})->with(['student', 'employee']);

it('does not need the password for a phone-only change', function () {
    $student = securityStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', ['email' => $student->email, 'phone' => '09175550001'])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->phone)->toBe('09175550001');
});

it('does not reveal whether an email is registered until the password is confirmed', function () {
    $student = securityStudent();
    $other = securityStudent(202609001);

    $this->actingAs($student, 'student')
        ->patch('/student/account', ['email' => $other->email, 'phone' => '09171234567', 'current_password' => 'wrong'])
        ->assertSessionHasErrors('current_password')
        ->assertSessionDoesntHaveErrors('email');

    $this->actingAs($student, 'student')
        ->patch('/student/account', ['email' => $other->email, 'phone' => '09171234567', 'current_password' => 'old-password'])
        ->assertSessionHasErrors('email');
});

it('keeps the contact update behind patient authentication', function () {
    $this->patch('/student/account', ['email' => 'x@example.com', 'phone' => '09171234567', 'current_password' => 'old-password'])
        ->assertRedirect(route('patient.login'));

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch('/student/account', ['email' => 'x@example.com', 'phone' => '09171234567'])
        ->assertRedirect(route('patient.login'));
});

// --- B. Password changes end other sessions ---------------------------------

it('signs out other sessions after a forgot-password reset', function () {
    Notification::fake();
    $student = securityStudent();
    $otherDevice = captureSession($this, $student, 'student', '/student/home');

    replaySession($this, [])->post(route('patient.password.email'), ['email' => $student->email]);
    $this->post(route('patient.password.verify.store'), ['code' => issuedCode($student)]);
    $this->post(route('patient.password.reset.store'), [
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertRedirect(route('patient.login'));

    replaySession($this, $otherDevice)->get('/student/home')->assertRedirect(route('patient.login'));
    $this->assertGuest('student');
});

it('signs out other sessions but keeps the current one after a signed-in password change', function () {
    Notification::fake();
    $student = securityStudent();
    $otherDevice = captureSession($this, $student, 'student', '/student/home');

    replaySession($this, [])->actingAs($student, 'student')->get('/student/home')->assertOk();
    $this->post(route('student.account.password.code'));
    $this->post(route('student.account.password.verify'), ['code' => issuedCode($student)])->assertSessionHasNoErrors();
    $this->put(route('student.account.password'), [
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertSessionHasNoErrors();

    // The session that changed the password stays signed in.
    $this->get('/student/home')->assertOk();

    replaySession($this, $otherDevice)->get('/student/home')->assertRedirect(route('patient.login'));
});

it('signs out a patient\'s sessions when staff reset their password', function () {
    $employee = securityEmployee();
    $patientSession = captureSession($this, $employee, 'employee', '/employee/home');

    replaySession($this, [])->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('patient.management.password.reset', ['type' => 'employee', 'id' => $employee->employee_number]), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertSessionHasNoErrors();

    replaySession($this, $patientSession)->get('/employee/home')->assertRedirect(route('patient.login'));
});

it('signs out a staff member\'s sessions when an admin resets their password', function () {
    $nurse = staffUser(Role::NURSE);
    $nurseSession = captureSession($this, $nurse, 'web', route('profile.edit'));

    replaySession($this, [])->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('staff.management.password.reset', $nurse->clinicStaff), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertSessionHasNoErrors();

    replaySession($this, $nurseSession)->get(route('profile.edit'))->assertRedirect(route('login'));
});

it('leaves other sessions alone when the password did not change', function () {
    $student = securityStudent();
    $otherDevice = captureSession($this, $student, 'student', '/student/home');

    replaySession($this, $otherDevice)->get('/student/home')->assertOk();
});

// --- C. Reset-code attempts ---------------------------------------------------

it('stops verifying a code after the attempt limit, even with the right code', function () {
    Notification::fake();
    $student = securityStudent();
    $service = app(PatientPasswordResetCodeService::class);
    $service->issue($student);
    $code = issuedCode($student);

    foreach (range(1, PatientPasswordResetCodeService::MAX_ATTEMPTS) as $ignored) {
        expect($service->verify($student, 'ZZZZZZ'))->toBeFalse();
    }

    expect($service->verify($student, $code))->toBeFalse()
        ->and(DB::table('patient_password_reset_codes')->value('attempts'))->toBe(PatientPasswordResetCodeService::MAX_ATTEMPTS);
});

it('does not let a guess that read a stale count slip past the limit', function () {
    Notification::fake();
    $student = securityStudent();
    $service = app(PatientPasswordResetCodeService::class);
    $service->issue($student);
    $code = issuedCode($student);

    // Model concurrent requests: right after this verify reads the code row
    // (attempts = 0), other requests use up every remaining attempt.
    $raced = false;
    DB::listen(function ($query) use (&$raced) {
        if (! $raced && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'patient_password_reset_codes')) {
            $raced = true;
            DB::table('patient_password_reset_codes')->update(['attempts' => PatientPasswordResetCodeService::MAX_ATTEMPTS]);
        }
    });

    expect($service->verify($student, $code))->toBeFalse()
        ->and($raced)->toBeTrue()
        ->and(DB::table('patient_password_reset_codes')->value('attempts'))->toBe(PatientPasswordResetCodeService::MAX_ATTEMPTS);
});

it('redeems a valid code exactly once', function () {
    Notification::fake();
    $student = securityStudent();
    $service = app(PatientPasswordResetCodeService::class);
    $service->issue($student);
    $code = issuedCode($student);

    expect($service->verify($student, 'ZZZZZZ'))->toBeFalse()
        ->and($service->verify($student, $code))->toBeTrue()
        ->and($service->verify($student, $code))->toBeFalse();
});

it('rejects an expired code', function () {
    Notification::fake();
    $student = securityStudent();
    $service = app(PatientPasswordResetCodeService::class);
    $service->issue($student);
    $code = issuedCode($student);

    $this->travel(11)->minutes();

    expect($service->verify($student, $code))->toBeFalse();
});

it('still enforces the issue cooldown and replaces the old code afterwards', function () {
    Notification::fake();
    $student = securityStudent();
    $service = app(PatientPasswordResetCodeService::class);

    expect($service->issue($student))->toBeTrue()
        ->and($service->issue($student))->toBeFalse();

    $this->travel(61)->seconds();

    expect($service->issue($student))->toBeTrue()
        ->and(DB::table('patient_password_reset_codes')->whereNull('used_at')->count())->toBe(1);
});

it('rate-limits signed-in code verification per account', function (string $guard) {
    $patient = $guard === 'student' ? securityStudent() : securityEmployee();

    foreach (range(1, 6) as $ignored) {
        $this->actingAs($patient, $guard)
            ->post(route("{$guard}.account.password.verify"), ['code' => 'ZZZZZZ'])
            ->assertStatus(302);
    }

    $this->actingAs($patient, $guard)
        ->post(route("{$guard}.account.password.verify"), ['code' => 'ZZZZZZ'])
        ->assertStatus(429);

    // A different patient is not locked out by someone else's guesses.
    $neighbour = $guard === 'student' ? securityStudent(202609002) : securityEmployee(2026090002);
    $this->actingAs($neighbour, $guard)
        ->post(route("{$guard}.account.password.verify"), ['code' => 'ZZZZZZ'])
        ->assertStatus(302);
})->with(['student', 'employee']);

it('gives the same forgot-password answer for known and unknown emails', function () {
    Notification::fake();
    $student = securityStudent();

    $generic = "If that email is on file, we've sent a verification code.";

    $known = $this->post(route('patient.password.email'), ['email' => $student->email])
        ->assertSessionHas('status', $generic);
    $this->flushSession();
    $unknown = $this->post(route('patient.password.email'), ['email' => 'nobody@example.com'])
        ->assertSessionHas('status', $generic);

    expect($known->headers->get('Location'))->toBe($unknown->headers->get('Location'));
});

// --- C-1. Email-change password guesses are rate-limited ---------------------

function contactPatch($test, Student|Employee $patient, string $guard, array $data, string $ip = '10.0.0.1')
{
    return $test->actingAs($patient, $guard)
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->patch("/{$guard}/account", $data + ['phone' => $patient->phone]);
}

it('rate-limits email-change password guesses per account', function (string $guard) {
    $patient = $guard === 'student' ? securityStudent() : securityEmployee();

    foreach (range(1, 6) as $i) {
        contactPatch($this, $patient, $guard, ['email' => "guess{$i}@example.com", 'current_password' => "wrong-{$i}"])
            ->assertStatus(302)
            ->assertSessionHasErrors('current_password');
    }

    // The 7th request is refused before the password is even checked — the
    // right password, a new email and a new client IP make no difference.
    contactPatch($this, $patient, $guard, ['email' => 'fresh@example.com', 'current_password' => 'old-password'], '203.0.113.9')
        ->assertStatus(429);

    expect($patient->refresh()->email)->toBe("secure{$patient->getKey()}@example.com");
})->with(['student', 'employee']);

it('keys the contact-update limit on the signed-in account, not the client', function (string $guard) {
    $patient = $guard === 'student' ? securityStudent() : securityEmployee();
    $neighbour = $guard === 'student' ? securityStudent(202609003) : securityEmployee(2026090003);

    foreach (range(1, 6) as $i) {
        contactPatch($this, $patient, $guard, ['email' => "guess{$i}@example.com", 'current_password' => 'wrong'], "198.51.100.{$i}");
    }

    contactPatch($this, $patient, $guard, ['email' => 'guess7@example.com', 'current_password' => 'wrong'], '198.51.100.7')
        ->assertStatus(429);

    // Same client IP as the locked-out account's last request, different
    // account: unaffected.
    contactPatch($this, $neighbour, $guard, ['email' => 'neighbour-new@example.com', 'current_password' => 'old-password'], '198.51.100.7')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route("{$guard}.account.edit"));
})->with(['student', 'employee']);

it('still accepts the right password within the limit', function () {
    $student = securityStudent();

    foreach (range(1, 5) as $i) {
        contactPatch($this, $student, 'student', ['email' => 'new-address@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
    }

    contactPatch($this, $student, 'student', ['email' => 'new-address@example.com', 'current_password' => 'old-password'])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->email)->toBe('new-address@example.com');
});

it('lifts the contact-update limit once the window passes', function () {
    $student = securityStudent();

    foreach (range(1, 6) as $i) {
        contactPatch($this, $student, 'student', ['email' => 'new-address@example.com', 'current_password' => 'wrong']);
    }
    contactPatch($this, $student, 'student', ['email' => $student->email])->assertStatus(429);

    $this->travel(61)->seconds();

    contactPatch($this, $student, 'student', ['email' => $student->email, 'phone' => '09175550009'])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->phone)->toBe('09175550009');
});

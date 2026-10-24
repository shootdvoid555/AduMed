<?php

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Services\PatientPasswordReset\PatientPasswordResetCodeService;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\LoadTestSeeder;
use Database\Seeders\StudentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

function pendingActivationStudent(int $number = 202603000, bool $mustChangePassword = true): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Pending',
        'last_name' => 'Student',
        'email' => "pending{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('original-password'),
        'must_change_password' => $mustChangePassword,
    ]);
}

function activationLinkFor(Student|Employee $patient): string
{
    return URL::temporarySignedRoute('patient.activate', now()->addDays(7), [
        'type' => $patient instanceof Student ? 'student' : 'employee',
        'id' => $patient->getKey(),
    ]);
}

function activationForm(string $password, string $email, string $phone = '0917 123 4567'): array
{
    return [
        'first_name' => 'Pending',
        'last_name' => 'Student',
        'birthdate' => '2001-02-03',
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
        'password_confirmation' => $password,
        'verified' => true,
    ];
}

function codeIssuanceStudent(int $number = 202603100): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Code',
        'last_name' => 'Student',
        'email' => "code{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('old-password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
    ]);
}

function liveCodeRow(Student $student): ?object
{
    return DB::table('patient_password_reset_codes')
        ->where('patient_type', 'student')
        ->where('patient_number', $student->student_number)
        ->whereNull('used_at')
        ->first();
}

// --- A2: activation links work once --------------------------------------

it('refuses to replay an activation link after the account is activated', function () {
    $student = pendingActivationStudent();
    $url = activationLinkFor($student);

    $this->post($url, activationForm('first-own-password', 'pending202603000@example.com'))
        ->assertRedirect(route('student.home'));

    auth('student')->logout();
    $this->flushSession();
    $after = $student->fresh();

    $this->get($url)
        ->assertRedirect(route('patient.login'))
        ->assertSessionHas('status');

    $this->post($url, activationForm('attacker-password', 'attacker@example.com', '0918 765 4321'))
        ->assertRedirect(route('patient.login'));

    $fresh = $student->fresh();
    expect(Hash::check('first-own-password', $fresh->password))->toBeTrue()
        ->and($fresh->email)->toBe('pending202603000@example.com')
        ->and($fresh->phone)->toBe($after->phone)
        ->and($fresh->birthdate->toDateString())->toBe('2001-02-03');
    $this->assertGuest('student');
});

it('refuses an already-activated account even with a freshly signed link', function () {
    $student = pendingActivationStudent(202603001, mustChangePassword: false);
    $url = activationLinkFor($student);

    $this->get($url)->assertRedirect(route('patient.login'));

    $this->post($url, activationForm('attacker-password', 'attacker@example.com'))
        ->assertRedirect(route('patient.login'));

    $fresh = $student->fresh();
    expect(Hash::check('original-password', $fresh->password))->toBeTrue()
        ->and($fresh->email)->toBe('pending202603001@example.com')
        ->and($fresh->birthdate)->toBeNull();
    $this->assertGuest('student');
});

it('rejects an expired activation link without activating or changing the account', function () {
    $student = pendingActivationStudent(202603002);
    $url = URL::temporarySignedRoute('patient.activate', now()->addDays(7), [
        'type' => 'student',
        'id' => $student->student_number,
    ]);

    $this->travel(8)->days();

    $this->get($url)->assertForbidden();
    $this->post($url, activationForm('attacker-password', 'attacker@example.com'))->assertForbidden();

    $fresh = $student->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and(Hash::check('original-password', $fresh->password))->toBeTrue()
        ->and($fresh->email)->toBe('pending202603002@example.com')
        ->and($fresh->birthdate)->toBeNull();
    $this->assertGuest('student');
});

it('activates an employee once and refuses to replay the link', function () {
    $employee = Employee::query()->create([
        'employee_number' => 2026030001,
        'first_name' => 'Pending',
        'last_name' => 'Employee',
        'email' => 'pending2026030001@example.com',
        'phone' => '09171234567',
        'password' => Hash::make('original-password'),
        'must_change_password' => true,
        'department_id' => departmentId('Registrar'),
    ]);
    $url = activationLinkFor($employee);

    expect($url)->toContain('/patient/activate/employee/2026030001');

    $this->get($url)->assertOk();
    $this->post($url, [
        ...activationForm('employee-own-password', 'pending2026030001@example.com'),
        'last_name' => 'Employee',
        'department_id' => $employee->department_id,
    ])->assertRedirect(route('employee.home'));

    $this->assertAuthenticatedAs($employee->fresh(), 'employee');
    expect($employee->fresh()->must_change_password)->toBeFalse();

    auth('employee')->logout();
    $this->flushSession();

    $this->get($url)->assertRedirect(route('patient.login'));
    $this->post($url, activationForm('attacker-password', 'attacker@example.com', '0918 765 4321'))
        ->assertRedirect(route('patient.login'));

    $fresh = $employee->fresh();
    expect(Hash::check('employee-own-password', $fresh->password))->toBeTrue()
        ->and($fresh->email)->toBe('pending2026030001@example.com')
        ->and($fresh->phone)->toBe('09171234567');
    $this->assertGuest('employee');
});

// --- A4: code issuance ---------------------------------------------------

it('throttles repeated forgot-password requests from one client', function () {
    Notification::fake();
    $student = codeIssuanceStudent();

    foreach (range(1, 6) as $_) {
        $this->post(route('patient.password.email'), ['email' => $student->email])->assertRedirect();
    }

    $this->post(route('patient.password.email'), ['email' => $student->email])->assertTooManyRequests();
});

it('throttles the in-portal code request routes', function (string $route) {
    Notification::fake();
    $student = codeIssuanceStudent();

    foreach (range(1, 6) as $_) {
        $this->actingAs($student, 'student')->post(route($route));
    }

    $this->actingAs($student, 'student')->post(route($route))->assertTooManyRequests();
})->with(['student.account.password.code', 'student.account.password.code.resend']);

it('keeps the code-request throttle separate from the verify and reset budget', function () {
    Notification::fake();
    $student = codeIssuanceStudent();

    foreach (range(1, 6) as $_) {
        $this->post(route('patient.password.email'), ['email' => $student->email]);
    }

    // The 6 code requests did not use up the shared throttle:6,1 bucket.
    $this->get(route('patient.password.verify'))->assertOk();
});

it('applies one per-patient cooldown across every issuing route', function () {
    Notification::fake();
    $student = codeIssuanceStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);
    $this->post(route('patient.password.resend'));
    $this->actingAs($student, 'student')->post(route('student.account.password.code'))
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'less than a minute ago'));
    $this->actingAs($student, 'student')->post(route('student.account.password.code.resend'));

    Notification::assertSentToTimes($student, PatientPasswordResetCodeNotification::class, 1);
    expect(DB::table('patient_password_reset_codes')->where('patient_number', $student->student_number)->count())->toBe(1);
});

it('does not reset the attempt counter or replace the code inside the cooldown', function () {
    Notification::fake();
    $student = codeIssuanceStudent();
    $service = app(PatientPasswordResetCodeService::class);

    expect($service->issue($student))->toBeTrue();
    $first = liveCodeRow($student);
    $service->verify($student, 'WRONG1');
    $service->verify($student, 'WRONG2');

    expect($service->issue($student))->toBeFalse();

    $current = liveCodeRow($student);
    expect($current->id)->toBe($first->id)
        ->and($current->attempts)->toBe(2);
    Notification::assertSentToTimes($student, PatientPasswordResetCodeNotification::class, 1);
});

it('issues a fresh code once the cooldown has passed', function () {
    Notification::fake();
    $student = codeIssuanceStudent();
    $service = app(PatientPasswordResetCodeService::class);

    $service->issue($student);
    $this->travel(PatientPasswordResetCodeService::COOLDOWN_SECONDS + 1)->seconds();

    expect($service->issue($student))->toBeTrue();
    Notification::assertSentToTimes($student, PatientPasswordResetCodeNotification::class, 2);
    expect(liveCodeRow($student)->attempts)->toBe(0);
});

it('still answers generically for an unknown email under the new throttle', function () {
    Notification::fake();
    $known = codeIssuanceStudent();

    $knownResponse = $this->post(route('patient.password.email'), ['email' => $known->email]);
    $unknownResponse = $this->post(route('patient.password.email'), ['email' => 'nobody@example.com']);

    $knownResponse->assertRedirect(route('patient.password.verify'));
    $unknownResponse->assertRedirect(route('patient.password.verify'));
    expect($unknownResponse->getSession()->get('status'))->toBe($knownResponse->getSession()->get('status'));
});

it('answers a logged-out resend during the cooldown the same as for an unknown email, sending nothing more', function () {
    Notification::fake();
    $known = codeIssuanceStudent();

    // Known email: the request issues a code, the resend lands inside the cooldown.
    $this->post(route('patient.password.email'), ['email' => $known->email]);
    $knownResend = $this->from(route('patient.password.verify'))->post(route('patient.password.resend'));

    // Unknown email: nothing is ever issued.
    $this->flushSession();
    $this->post(route('patient.password.email'), ['email' => 'nobody@example.com']);
    $unknownResend = $this->from(route('patient.password.verify'))->post(route('patient.password.resend'));

    $knownResend->assertRedirect(route('patient.password.verify'))->assertSessionHasNoErrors();
    $unknownResend->assertRedirect(route('patient.password.verify'))->assertSessionHasNoErrors();
    expect($knownResend->getSession()->get('status'))
        ->toBe($unknownResend->getSession()->get('status'))
        ->toBe("If that email is on file, we've sent a new verification code.");

    Notification::assertSentToTimes($known, PatientPasswordResetCodeNotification::class, 1);
    expect(DB::table('patient_password_reset_codes')->where('patient_number', $known->student_number)->count())->toBe(1);
});

// --- A6: test-data seeders refuse production ----------------------------

it('refuses to run each test-data seeder in production, before touching data', function (string $seeder) {
    $before = [Student::count(), Employee::count()];
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'refuses to run in production');

    expect([Student::count(), Employee::count()])->toBe($before);
})->with([StudentSeeder::class, EmployeeSeeder::class, LoadTestSeeder::class]);

// --- Email wording -------------------------------------------------------

it('words the activation email accurately, without the password convention', function () {
    $student = pendingActivationStudent(202603200);

    $rendered = (string) (new PatientAccountCreatedNotification($student))->toMail($student)->render();

    expect($rendered)
        ->toContain('Activate my account')
        ->toContain('works only once')
        ->not->toContain('cannot be used until it is activated')
        ->not->toContain('staff can issue a new one')
        ->not->toMatch('/surname|last name|student number|ID number/i');
});

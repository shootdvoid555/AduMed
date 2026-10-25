<?php

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Support\Rbac\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

function pendingPatient(int $number = 202604000, array $attributes = []): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Pending',
        'last_name' => 'Patient',
        'email' => "pending{$number}@example.com",
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
        ...$attributes,
    ]);
}

function activationLinkRoute(Student|Employee $patient): string
{
    return route('patient.management.activation-link', [
        'type' => $patient instanceof Student ? 'student' : 'employee',
        'id' => $patient->getKey(),
    ]);
}

/** The signed URL a sent activation email carries. */
function sentActivationUrl(Student|Employee $patient): string
{
    $url = null;

    Notification::assertSentTo($patient, PatientAccountCreatedNotification::class, function ($notification) use ($patient, &$url) {
        $url = $notification->toMail($patient)->actionUrl;

        return true;
    });

    return $url;
}

// --- Staff activation-link issuance --------------------------------------

it('lets patient-management staff send a pending patient an activation link without activating them', function () {
    Notification::fake();
    Log::spy();
    $patient = pendingPatient();
    $passwordBefore = $patient->password;

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(activationLinkRoute($patient))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'activation-link-sent');

    Notification::assertSentTo($patient, PatientAccountCreatedNotification::class);
    $fresh = $patient->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and($fresh->password)->toBe($passwordBefore);

    // Audit who sent it to whom — and nothing that could rebuild the link.
    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) use ($patient) {
        return $message === 'Patient activation link issued.'
            && $context['patient_id'] === $patient->student_number
            && $context['patient_type'] === 'student'
            && ! str_contains(json_encode($context), 'signature')
            && ! str_contains(json_encode($context), 'http');
    })->once();
});

it('works for a pending employee as well', function () {
    Notification::fake();
    $employee = Employee::query()->create([
        'employee_number' => 2026040001,
        'first_name' => 'Pending',
        'last_name' => 'Employee',
        'email' => 'pending2026040001@example.com',
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
    ]);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(activationLinkRoute($employee))
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($employee, PatientAccountCreatedNotification::class);
});

it('refuses staff without the patient management permission', function () {
    Notification::fake();
    $patient = pendingPatient();
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->permissionOverrides()->create(['permission_key' => 'patient_management', 'granted' => false]);

    $this->actingAs($nurse->fresh())->post(activationLinkRoute($patient))->assertForbidden();

    Notification::assertNothingSent();
});

it('refuses an account that is already activated', function () {
    Notification::fake();
    $patient = pendingPatient(202604001, ['must_change_password' => false]);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(activationLinkRoute($patient))
        ->assertSessionHasErrors('activation');

    Notification::assertNothingSent();
});

it('refuses a pending patient with no email on file, leaving them pending', function () {
    Notification::fake();
    $patient = pendingPatient(202604002, ['email' => null, 'phone' => '09171234567']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(activationLinkRoute($patient))
        ->assertSessionHasErrors('activation');

    Notification::assertNothingSent();
    expect($patient->fresh()->must_change_password)->toBeTrue();
});

it('sends a link that activates once, and cannot be replayed or used after expiry', function () {
    Notification::fake();
    $patient = pendingPatient(202604003);

    $this->actingAs(staffUser(Role::DIRECTOR))->post(activationLinkRoute($patient));
    $url = sentActivationUrl($patient);
    auth('web')->logout();
    $this->flushSession();

    $this->post($url, [
        'first_name' => 'Pending',
        'last_name' => 'Patient',
        'birthdate' => '2001-02-03',
        'email' => 'pending202604003@example.com',
        'phone' => '0917 123 4567',
        'password' => 'their-own-password',
        'password_confirmation' => 'their-own-password',
        'verified' => true,
    ])->assertRedirect(route('student.home'));

    expect($patient->fresh()->must_change_password)->toBeFalse();

    auth('student')->logout();
    $this->flushSession();
    $this->get($url)->assertRedirect(route('patient.login'));

    // A second, unused link for a still-pending patient lapses after 7 days.
    $other = pendingPatient(202604004);
    $this->actingAs(staffUser(Role::DIRECTOR))->post(activationLinkRoute($other));
    $otherUrl = sentActivationUrl($other);
    auth('web')->logout();
    $this->flushSession();
    $this->travel(8)->days();

    $this->get($otherUrl)->assertForbidden();
    expect($other->fresh()->must_change_password)->toBeTrue();
});

it('shows the pending state on the patient management roster', function () {
    pendingPatient(202604005);
    pendingPatient(202604006, ['must_change_password' => false]);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page->where('patients.data', function ($rows) {
            $rows = collect($rows)->keyBy('id');

            return $rows[202604005]['pending_activation'] === true
                && $rows[202604006]['pending_activation'] === false;
        }));
});

// --- Staff password reset no longer activates a pending account ----------

it('refuses a staff password reset for a pending patient, changing nothing', function () {
    Notification::fake();
    $patient = pendingPatient(202604007);
    $before = $patient->password;

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202604007]), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertSessionHasErrors('password');

    $fresh = $patient->fresh();
    expect($fresh->password)->toBe($before)
        ->and(Hash::check('N3w-Str0ng-Pass!', $fresh->password))->toBeFalse()
        ->and($fresh->must_change_password)->toBeTrue();
    Notification::assertNothingSent();
});

// --- No registration path keeps the retired convention -------------------

it('gives CSV-imported students and employees no surname plus ID password', function () {
    Notification::fake();
    $staff = staffUser(Role::DIRECTOR);

    $this->actingAs($staff)->post('/clinical/patients/import/students', [
        'file' => UploadedFile::fake()->createWithContent('students.csv',
            "student_number,first_name,last_name,email,phone\n202604010,Ana,Reyes,ana.reyes@example.com,09171234567\n"),
    ]);
    $this->actingAs($staff)->post('/clinical/patients/import/employees', [
        'file' => UploadedFile::fake()->createWithContent('employees.csv',
            "employee_number,first_name,last_name,email,phone\n2026040010,Ben,Cruz,ben.cruz@example.com,09171234568\n"),
    ]);

    $student = Student::query()->findOrFail(202604010);
    $employee = Employee::query()->findOrFail(2026040010);

    expect(Hash::check('reyes202604010', $student->password))->toBeFalse()
        ->and(Hash::check('cruz2026040010', $employee->password))->toBeFalse()
        ->and($student->must_change_password)->toBeTrue()
        ->and($employee->must_change_password)->toBeTrue();
    // Imports always carry an email, so each patient gets an activation link.
    Notification::assertSentTo($student, PatientAccountCreatedNotification::class);
    Notification::assertSentTo($employee, PatientAccountCreatedNotification::class);
});

// --- Clinical care never waits on portal activation -----------------------

it('lets a quick-registered walk-in with no contact details be treated straight away', function () {
    Notification::fake();
    $staff = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($staff)->postJson('/clinical/patients/quick', [
        'student_number' => 202604020,
        'first_name' => 'Walk',
        'last_name' => 'In',
    ])->assertCreated();

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), ['student_id' => 202604020])
        ->assertCreated();

    $this->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => 202604020]))
        ->assertOk();

    expect(Student::query()->findOrFail(202604020)->must_change_password)->toBeTrue();
    Notification::assertNothingSent();
});

it('tells a phone-only patient to ask the clinic for an email rather than to check one', function () {
    $phoneOnly = new Student(['first_name' => 'Walk', 'last_name' => 'In', 'phone' => '09171234567']);
    $withEmail = new Student(['first_name' => 'Walk', 'last_name' => 'In', 'phone' => '09171234567', 'email' => 'w@example.com']);

    $phoneOnlySms = (new PatientAccountCreatedNotification($phoneOnly))->toSms($phoneOnly);
    $withEmailSms = (new PatientAccountCreatedNotification($withEmail))->toSms($withEmail);

    expect($phoneOnlySms)->not->toContain('Check your email')
        ->toContain('ask the clinic to add your email address')
        ->and(strlen($phoneOnlySms))->toBeLessThanOrEqual(155)
        ->and($withEmailSms)->toContain('Check your email');
});

// --- Forgot-password is no way to activate a pending account ------------

function pendingEmployee(int $number = 2026040100, array $attributes = []): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Pending',
        'last_name' => 'Employee',
        'email' => "pending{$number}@example.com",
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
        ...$attributes,
    ]);
}

dataset('pending patients', [
    'student' => fn () => pendingPatient(202604030),
    'employee' => fn () => pendingEmployee(2026040130),
]);

it('answers a pending patient\'s forgot-password request like an unknown email, sending no code', function (Student|Employee $patient) {
    Notification::fake();

    $pending = $this->post(route('patient.password.email'), ['email' => $patient->email]);
    $unknown = $this->post(route('patient.password.email'), ['email' => 'nobody-here@example.com']);

    $pending->assertRedirect(route('patient.password.verify'));
    expect($pending->getSession()->get('status'))->toBe($unknown->getSession()->get('status'));

    $this->post(route('patient.password.resend'));

    Notification::assertNothingSent();
    $fresh = $patient->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and(Hash::check('unknown-random-secret', $fresh->password))->toBeTrue();
})->with('pending patients');

it('rejects a code held by a pending patient, leaving them pending', function (Student|Employee $patient) {
    Notification::fake();

    // A code issued before this rule existed, still live in the table.
    $code = null;
    app(\App\Services\PatientPasswordReset\PatientPasswordResetCodeService::class)->issue($patient);
    Notification::assertSentTo($patient, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    $this->withSession(['patient_password_reset.email' => $patient->email])
        ->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertSessionHasErrors(['code' => 'The verification code is invalid or has expired.']);

    expect($patient->fresh()->must_change_password)->toBeTrue();
})->with('pending patients');

it('refuses to set a password for a pending patient even with a verified reset session, changing nothing', function (Student|Employee $patient) {
    $this->withSession([
        'patient_password_reset.verified_type' => $patient instanceof Student ? 'student' : 'employee',
        'patient_password_reset.verified_number' => $patient->getKey(),
        'patient_password_reset.verified_at' => now(),
    ])->post(route('patient.password.reset.store'), [
        'password' => 'their-own-password',
        'password_confirmation' => 'their-own-password',
    ])->assertRedirect(route('patient.password.request'))
        ->assertSessionHas('status', 'Patient not found. Please start over.');

    $fresh = $patient->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and(Hash::check('their-own-password', $fresh->password))->toBeFalse();
})->with('pending patients');

it('still lets an activated patient reset a forgotten password and log in with it', function (string $type) {
    Notification::fake();
    $patient = $type === 'student'
        ? pendingPatient(202604040, ['must_change_password' => false])
        : pendingEmployee(2026040140, ['must_change_password' => false]);

    $this->post(route('patient.password.email'), ['email' => $patient->email]);

    $code = null;
    Notification::assertSentTo($patient, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    $this->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertRedirect(route('patient.password.reset'));
    $this->post(route('patient.password.reset.store'), [
        'password' => 'their-new-password',
        'password_confirmation' => 'their-new-password',
    ])->assertRedirect(route('patient.login'));

    $fresh = $patient->fresh();
    expect(Hash::check('their-new-password', $fresh->password))->toBeTrue()
        ->and($fresh->must_change_password)->toBeFalse();

    $this->post(route('patient.login.store'), [
        'id_number' => $patient->getKey(),
        'password' => 'their-new-password',
    ]);
    $this->assertAuthenticatedAs($fresh, $type);
})->with(['student', 'employee']);

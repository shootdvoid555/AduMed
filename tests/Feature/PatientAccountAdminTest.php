<?php

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientAccountSecurityNotification;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/*
 * patient_account_admin: setting a patient's password, sending an activation
 * link, and changing their email or active status. patient_management alone
 * (what physicians and dentists hold) covers the roster and ordinary fields.
 */

function paStudent(array $attributes = []): Student
{
    return Student::create([
        'student_number' => 202300001,
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'email' => 'ana@example.com',
        'password' => 'password',
        'birthdate' => '2004-01-01',
        'must_change_password' => false,
        ...$attributes,
    ]);
}

function paEmployee(array $attributes = []): Employee
{
    return Employee::create([
        'employee_number' => 2023000001,
        'first_name' => 'Ben',
        'last_name' => 'Santos',
        'email' => 'ben@example.com',
        'password' => 'password',
        'birthdate' => '1990-01-01',
        'must_change_password' => false,
        ...$attributes,
    ]);
}

/** The Manage modal's profile payload for $patient, with $overrides applied. */
function paPayload(Student|Employee $patient, array $overrides = []): array
{
    return [
        'first_name' => $patient->first_name,
        'last_name' => $patient->last_name,
        'birthdate' => $patient->birthdate?->toDateString(),
        'email' => $patient->email,
        'is_active' => $patient->is_active !== false,
        ...$overrides,
    ];
}

function paStaff(string $role, array $overrides = []): User
{
    $user = staffUser($role);

    foreach ($overrides as $key => $granted) {
        $user->clinicStaff->permissionOverrides()->create(['permission_key' => $key, 'granted' => $granted]);
    }

    return $user->fresh();
}

$newPassword = ['password' => 'N3w-Str0ng-Pass!', 'password_confirmation' => 'N3w-Str0ng-Pass!'];

dataset('clinical roles', [Role::PHYSICIAN, Role::DENTIST]);
dataset('account admin roles', [Role::DIRECTOR, Role::SUPER_ADMIN]);

it('gives patient_account_admin to Super Admin and Director only by default', function () {
    foreach (Role::DEFAULT_PERMISSIONS as $role => $permissions) {
        expect(in_array(Permission::PATIENT_ACCOUNT_ADMIN, $permissions, true))
            ->toBe(in_array($role, [Role::SUPER_ADMIN, Role::DIRECTOR], true));
    }
});

// --- Authorization -----------------------------------------------------------

it('refuses a clinical role a direct password reset', function (string $role) use ($newPassword) {
    Notification::fake();
    $student = paStudent();
    $before = $student->password;

    $this->actingAs(staffUser($role))
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertForbidden();

    expect($student->refresh()->password)->toBe($before);
    Notification::assertNothingSent();
})->with('clinical roles');

it('refuses a clinical role an activation link', function (string $role) {
    Notification::fake();
    paStudent(['must_change_password' => true]);

    $this->actingAs(staffUser($role))
        ->post(route('patient.management.activation-link', ['type' => 'student', 'id' => 202300001]))
        ->assertForbidden();

    Notification::assertNothingSent();
})->with('clinical roles');

it('refuses a clinical role an email change', function (string $role) {
    Notification::fake();
    $employee = paEmployee();

    $this->actingAs(staffUser($role))
        ->patch(route('patient.management.update', ['type' => 'employee', 'id' => 2023000001]), paPayload($employee, ['email' => 'attacker@example.com']))
        ->assertForbidden();

    expect($employee->refresh()->email)->toBe('ben@example.com');
    Notification::assertNothingSent();
})->with('clinical roles');

it('refuses a clinical role a status change', function (string $role) {
    $student = paStudent();

    $this->actingAs(staffUser($role))
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['is_active' => false]))
        ->assertForbidden();

    expect($student->refresh()->is_active)->toBeTrue();
})->with('clinical roles');

it('still lets a clinical role view the roster and edit ordinary fields', function (string $role) {
    Notification::fake();
    $student = paStudent();
    $staff = staffUser($role);

    $this->actingAs($staff)->get(route('patient.management.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canAdministerAccounts', false));

    // The modal re-sends email and status unchanged; that must not need the
    // account permission. Email casing differs to prove the hash comparison.
    $this->actingAs($staff)
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, [
            'email' => 'ANA@example.com',
            'last_name' => 'Reyes-Cruz',
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($student->refresh()->last_name)->toBe('Reyes-Cruz');
    Notification::assertNothingSent();
})->with('clinical roles');

it('lets Director and Super Admin use every protected operation', function (string $role) use ($newPassword) {
    Notification::fake();
    $student = paStudent();
    paEmployee(['must_change_password' => true]);
    $staff = staffUser($role);

    $this->actingAs($staff)->get(route('patient.management.index'))
        ->assertInertia(fn ($page) => $page->where('canAdministerAccounts', true));

    $this->actingAs($staff)
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['email' => 'ana.new@example.com', 'is_active' => false]))
        ->assertSessionHasNoErrors();

    $student->refresh();
    expect($student->email)->toBe('ana.new@example.com')->and($student->is_active)->toBeFalse();

    $this->actingAs($staff)
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertSessionHasNoErrors();

    $this->actingAs($staff)
        ->post(route('patient.management.activation-link', ['type' => 'employee', 'id' => 2023000001]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'activation-link-sent');
})->with('account admin roles');

it('enables the protected operations when patient_account_admin is granted by override', function () use ($newPassword) {
    Notification::fake();
    $student = paStudent();
    $physician = paStaff(Role::PHYSICIAN, [Permission::PATIENT_ACCOUNT_ADMIN => true]);

    $this->actingAs($physician)
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['email' => 'ana.new@example.com']))
        ->assertSessionHasNoErrors();

    $this->actingAs($physician)
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertSessionHasNoErrors();

    expect(Hash::check('N3w-Str0ng-Pass!', $student->refresh()->password))->toBeTrue();
});

it('disables the protected operations when patient_account_admin is revoked from a role that has it by default', function () use ($newPassword) {
    Notification::fake();
    $student = paStudent();
    paEmployee(['must_change_password' => true]);
    $director = paStaff(Role::DIRECTOR, [Permission::PATIENT_ACCOUNT_ADMIN => false]);

    $this->actingAs($director)
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertForbidden();
    $this->actingAs($director)
        ->post(route('patient.management.activation-link', ['type' => 'employee', 'id' => 2023000001]))
        ->assertForbidden();
    $this->actingAs($director)
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['is_active' => false]))
        ->assertForbidden();

    // patient_management itself is untouched by the revocation.
    $this->actingAs($director)
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['first_name' => 'Anna']))
        ->assertSessionHasNoErrors();
    expect($student->refresh()->first_name)->toBe('Anna');
});

it('does not let patient_account_admin stand in for patient_management', function () use ($newPassword) {
    paStudent();
    $nurse = paStaff(Role::NURSE, [Permission::PATIENT_ACCOUNT_ADMIN => true]);

    $this->actingAs($nurse)
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertForbidden();
});

// --- Password safeguards -----------------------------------------------------

it('makes the patient choose their own password after a staff reset, for both guards', function (string $type, string $guard, int $id, string $completeRoute) use ($newPassword) {
    Notification::fake();
    $type === 'student' ? paStudent() : paEmployee();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => $type, 'id' => $id]), $newPassword)
        ->assertSessionHasNoErrors();

    // Normal login still works with the staff-set password...
    $this->post(route('patient.login.store'), ['id_number' => $id, 'password' => 'N3w-Str0ng-Pass!']);
    $this->assertAuthenticated($guard);

    // ...but every portal page sends the patient to set their own first.
    $this->get("/{$type}/home")->assertRedirect(route($completeRoute));
    $this->get("/{$type}/appointments")->assertRedirect(route($completeRoute));
    $this->get(route($completeRoute))->assertOk();
})->with([
    'student' => ['student', 'student', 202300001, 'student.profile.complete'],
    'employee' => ['employee', 'employee', 2023000001, 'employee.profile.complete'],
]);

it('keeps rejecting a deactivated patient after a staff reset', function () use ($newPassword) {
    Notification::fake();
    paStudent(['is_active' => false]);

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword);
    auth('web')->logout();

    $this->post(route('patient.login.store'), ['id_number' => 202300001, 'password' => 'N3w-Str0ng-Pass!'])
        ->assertSessionHasErrors('id_number');
    $this->assertGuest('student');
});

// --- Notifications -----------------------------------------------------------

it('sends the password reset notice to the email on file, without the password', function () use ($newPassword) {
    Notification::fake();
    $employee = paEmployee();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'employee', 'id' => 2023000001]), $newPassword);

    Notification::assertSentTo($employee, PatientAccountSecurityNotification::class, function ($notification, $channels, $notifiable) {
        $mail = $notification->toMail($notifiable);
        $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);

        return $notification->change === PatientAccountSecurityNotification::PASSWORD_RESET
            && $notifiable->routeNotificationFor('mail') === 'ben@example.com'
            && ! str_contains($text, 'N3w-Str0ng-Pass!');
    });
});

it('sends the email change notice to the old address only', function () {
    Notification::fake();
    $student = paStudent();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['email' => 'ana.new@example.com']))
        ->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        PatientAccountSecurityNotification::class,
        function ($notification, $channels, AnonymousNotifiable $notifiable) {
            $mail = $notification->toMail($notifiable);
            $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines]);

            return $notification->change === PatientAccountSecurityNotification::EMAIL_CHANGED
                && $notifiable->routes['mail'] === 'ana@example.com'
                && ! str_contains($text, 'ana.new@example.com');
        },
    );
    // Nothing to the new address, and nothing to the patient model (which now routes there).
    Notification::assertNotSentTo($student->refresh(), PatientAccountSecurityNotification::class);
    Notification::assertCount(1);
});

it('sends no email change notice when the email did not change', function () {
    Notification::fake();
    $student = paStudent();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['first_name' => 'Anna']));

    Notification::assertNothingSent();
});

it('keeps the account change applied when the security notice cannot be sent', function () use ($newPassword) {
    $student = paStudent();
    Log::spy();
    $this->mock(Dispatcher::class, fn ($mock) => $mock->shouldReceive('sendNow')->andThrow(new RuntimeException('provider down')));

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['email' => 'ana.new@example.com']))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'password-reset');

    $student->refresh();
    expect($student->email)->toBe('ana.new@example.com')
        ->and(Hash::check('N3w-Str0ng-Pass!', $student->password))->toBeTrue()
        ->and($student->password_change_required)->toBeTrue()
        ->and(AuditLog::where('action', AuditLog::PATIENT_UPDATED)->count())->toBe(1)
        ->and(AuditLog::where('action', AuditLog::PATIENT_PASSWORD_RESET)->count())->toBe(1);

    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $context['purpose'] === 'account-security-notice'
        && ! str_contains(json_encode($context), 'example.com'))->twice();
});

// --- Audit log ---------------------------------------------------------------

it('leaves an unchanged email out of the audit diff', function () {
    $student = paStudent();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['first_name' => 'Anna']));

    $changes = AuditLog::where('action', AuditLog::PATIENT_UPDATED)->sole()->changes;

    expect($changes)->not->toHaveKey('email')
        ->and($changes['first_name'])->toBe(['Ana', 'Anna']);
});

it('records a changed email as "changed", never its value', function () {
    Notification::fake();
    $student = paStudent();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.update', ['type' => 'student', 'id' => 202300001]), paPayload($student, ['email' => 'ana.new@example.com']));

    $log = AuditLog::where('action', AuditLog::PATIENT_UPDATED)->sole();

    expect($log->changes['email'])->toBe('changed')
        ->and(json_encode($log->changes))->not->toContain('ana@example.com')
        ->and(json_encode($log->changes))->not->toContain('ana.new@example.com');
});

it('still records the password reset event without the password', function () use ($newPassword) {
    Notification::fake();
    paStudent();

    $this->actingAs(staffUser())
        ->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => 202300001]), $newPassword);

    $log = AuditLog::where('action', AuditLog::PATIENT_PASSWORD_RESET)->sole();

    expect(json_encode($log->toArray()))->not->toContain('N3w-Str0ng-Pass!');
});

it('still sends the activation invite, not a security notice, for a pending patient', function () {
    Notification::fake();
    $employee = paEmployee(['must_change_password' => true]);

    $this->actingAs(staffUser())
        ->post(route('patient.management.activation-link', ['type' => 'employee', 'id' => 2023000001]))
        ->assertSessionHas('status', 'activation-link-sent');

    Notification::assertSentTo($employee, PatientAccountCreatedNotification::class);
    Notification::assertNotSentTo($employee, PatientAccountSecurityNotification::class);
});

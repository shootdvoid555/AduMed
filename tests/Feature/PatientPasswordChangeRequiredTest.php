<?php

use App\Http\Middleware\EnsureProfileIsComplete;
use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/*
 * password_change_required (staff chose the password) is kept apart from
 * must_change_password (never activated). The second is what makes an
 * activation link single-use, so a staff reset must never set it.
 */

function pcrPending(string $type): Student|Employee
{
    $base = [
        'first_name' => 'Pat',
        'last_name' => 'Ient',
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
    ];

    return $type === 'student'
        ? Student::create(['student_number' => 202605001, 'email' => 'pat.student@example.com', ...$base])
        : Employee::create(['employee_number' => 2026050001, 'email' => 'pat.employee@example.com', ...$base]);
}

function pcrActive(string $type): Student|Employee
{
    $base = [
        'first_name' => 'Pat',
        'last_name' => 'Ient',
        'password' => Hash::make('their-own-password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ];

    return $type === 'student'
        ? Student::create(['student_number' => 202605001, 'email' => 'pat.student@example.com', ...$base])
        : Employee::create(['employee_number' => 2026050001, 'email' => 'pat.employee@example.com', ...$base]);
}

function pcrRef(Student|Employee $patient): array
{
    return ['type' => $patient instanceof Student ? 'student' : 'employee', 'id' => $patient->getKey()];
}

function pcrStaffReset($test, Student|Employee $patient, string $password = 'Staff-Set-Pass-1!')
{
    $response = $test->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('patient.management.password.reset', pcrRef($patient)), [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    // Signed out, but the session (and any validation errors) is kept for
    // the caller's assertions.
    auth('web')->logout();

    return $response;
}

/** The activation form, filled in by whoever holds the link. */
function pcrActivationForm(string $email, string $password): array
{
    return [
        'first_name' => 'Pat',
        'last_name' => 'Ient',
        'birthdate' => '2000-01-01',
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $password,
        'verified' => true,
        'privacy_consent' => true,
    ];
}

dataset('patient types', ['student', 'employee']);

// --- Activation-link reuse ---------------------------------------------------

it('keeps a used activation link dead after a staff password reset', function (string $type) {
    Notification::fake();
    $patient = pcrPending($type);

    // 1-2. Staff send the link; the patient activates with it.
    $this->actingAs(staffUser(Role::DIRECTOR))->post(route('patient.management.activation-link', pcrRef($patient)));
    $url = null;
    Notification::assertSentTo($patient, PatientAccountCreatedNotification::class, function ($n) use ($patient, &$url) {
        $url = $n->toMail($patient)->actionUrl;

        return true;
    });
    auth('web')->logout();
    $this->flushSession();

    $this->post($url, pcrActivationForm($patient->email, 'their-own-password'))->assertRedirect(route("{$type}.home"));
    auth($type)->logout();
    $this->flushSession();

    // 3. Staff reset the password.
    pcrStaffReset($this, $patient)->assertSessionHasNoErrors();

    // 4-5. The old link, still inside its 7 days, is refused on both verbs.
    $this->get($url)->assertRedirect(route('patient.login'));
    $this->post($url, pcrActivationForm('attacker@example.com', 'attacker-chosen-1!'))->assertRedirect(route('patient.login'));

    $fresh = $patient->fresh();
    expect($fresh->email)->toBe($patient->email)
        ->and(Hash::check('Staff-Set-Pass-1!', $fresh->password))->toBeTrue()
        ->and(Hash::check('attacker-chosen-1!', $fresh->password))->toBeFalse()
        ->and($fresh->must_change_password)->toBeFalse();
    $this->assertGuest($type);
})->with('patient types');

it('still refuses a staff reset for a pending account, which must be activated', function (string $type) {
    $patient = pcrPending($type);

    pcrStaffReset($this, $patient)->assertSessionHasErrors('password');

    $fresh = $patient->fresh();
    expect($fresh->must_change_password)->toBeTrue()
        ->and($fresh->password_change_required)->toBeFalse()
        ->and(Hash::check('unknown-random-secret', $fresh->password))->toBeTrue();
})->with('patient types');

// --- Password-change state ---------------------------------------------------

it('sets password_change_required on a staff reset without touching activation state', function (string $type) {
    Notification::fake();
    $patient = pcrActive($type);

    pcrStaffReset($this, $patient)->assertSessionHasNoErrors();

    $fresh = $patient->fresh();
    expect($fresh->password_change_required)->toBeTrue()
        ->and($fresh->must_change_password)->toBeFalse();
})->with('patient types');

it('makes the patient change a staff-set password before using the portal, then clears the flag', function (string $type) {
    Notification::fake();
    $patient = pcrActive($type);
    pcrStaffReset($this, $patient);

    $this->post(route('patient.login.store'), ['id_number' => $patient->getKey(), 'password' => 'Staff-Set-Pass-1!']);
    $this->assertAuthenticated($type);

    foreach (["/{$type}/home", "/{$type}/appointments", "/{$type}/account"] as $page) {
        $this->get($page)->assertRedirect(route("{$type}.profile.complete"));
    }

    // A failed change (wrong current password) leaves the flag set.
    $this->post(route("{$type}.profile.complete.store"), [
        ...pcrActivationForm($patient->email, 'brand-new-pass-1!'),
        'current_password' => 'wrong',
    ])->assertSessionHasErrors('current_password');
    expect($patient->fresh()->password_change_required)->toBeTrue();

    // As does one that fails password validation.
    $this->post(route("{$type}.profile.complete.store"), [
        ...pcrActivationForm($patient->email, 'short'),
        'current_password' => 'Staff-Set-Pass-1!',
    ])->assertSessionHasErrors('password');
    expect($patient->fresh()->password_change_required)->toBeTrue();

    $this->post(route("{$type}.profile.complete.store"), [
        ...pcrActivationForm($patient->email, 'brand-new-pass-1!'),
        'current_password' => 'Staff-Set-Pass-1!',
    ])->assertRedirect(route("{$type}.home"));

    $fresh = $patient->fresh();
    expect($fresh->password_change_required)->toBeFalse()
        ->and(Hash::check('brand-new-pass-1!', $fresh->password))->toBeTrue();
    $this->get("/{$type}/home")->assertOk();
})->with('patient types');

it('allows a second staff reset of an activated account', function (string $type) {
    Notification::fake();
    $patient = pcrActive($type);

    pcrStaffReset($this, $patient, 'First-Staff-Pass-1!')->assertSessionHasNoErrors();
    pcrStaffReset($this, $patient, 'Second-Staff-Pass-2!')->assertSessionHasNoErrors();

    $fresh = $patient->fresh();
    expect(Hash::check('Second-Staff-Pass-2!', $fresh->password))->toBeTrue()
        ->and($fresh->password_change_required)->toBeTrue();
})->with('patient types');

it('keeps self-service forgot-password working after a staff reset, and clears the flag', function (string $type) {
    Notification::fake();
    $patient = pcrActive($type);
    pcrStaffReset($this, $patient);

    $this->post(route('patient.password.email'), ['email' => $patient->email]);

    $code = null;
    Notification::assertSentTo($patient, PatientPasswordResetCodeNotification::class, function ($n) use (&$code) {
        $code = $n->code;

        return true;
    });

    $this->post(route('patient.password.verify.store'), ['code' => $code])->assertSessionHasNoErrors();

    // Failed validation first: nothing changes.
    $this->post(route('patient.password.reset.store'), ['password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');
    expect($patient->fresh()->password_change_required)->toBeTrue();

    $this->post(route('patient.password.reset.store'), [
        'password' => 'recovered-pass-1!',
        'password_confirmation' => 'recovered-pass-1!',
    ])->assertRedirect(route('patient.login'));

    $fresh = $patient->fresh();
    expect(Hash::check('recovered-pass-1!', $fresh->password))->toBeTrue()
        ->and($fresh->password_change_required)->toBeFalse()
        ->and($fresh->must_change_password)->toBeFalse();
})->with('patient types');

it('clears the flag on the signed-in password change, and not when it fails', function (string $type) {
    // This route sits behind profile.complete, so in practice the flag is
    // already clear here; the write must still clear it, never set it.
    $patient = pcrActive($type);
    $patient->forceFill(['password_change_required' => true])->saveQuietly();

    $route = route("{$type}.account.password");
    $session = ['patient_password_reset.logged_in_verified_at' => now()->toIso8601String()];

    // Bypass the profile gate to exercise the write path directly.
    $this->withoutMiddleware(EnsureProfileIsComplete::class);

    $this->actingAs($patient, $type)->withSession($session)
        ->put($route, ['password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');
    expect($patient->fresh()->password_change_required)->toBeTrue();

    $this->actingAs($patient, $type)->withSession($session)
        ->put($route, ['password' => 'changed-pass-1!', 'password_confirmation' => 'changed-pass-1!'])
        ->assertSessionHasNoErrors();
    expect($patient->fresh()->password_change_required)->toBeFalse();
})->with('patient types');

it('keeps a deactivated patient out after a staff reset', function (string $type) {
    Notification::fake();
    $patient = pcrActive($type);
    $patient->update(['is_active' => false]);
    pcrStaffReset($this, $patient);

    $this->post(route('patient.login.store'), ['id_number' => $patient->getKey(), 'password' => 'Staff-Set-Pass-1!'])
        ->assertSessionHasErrors('id_number');
    $this->assertGuest($type);
})->with('patient types');

// --- Patient-management authorization additions -----------------------------

it('refuses a clinical role an employee status change', function (string $role) {
    $employee = pcrActive('employee');

    $this->actingAs(staffUser($role))
        ->patch(route('patient.management.update', pcrRef($employee)), [
            'first_name' => 'Pat',
            'last_name' => 'Ient',
            'birthdate' => '2000-01-01',
            'email' => 'pat.employee@example.com',
            'is_active' => false,
        ])->assertForbidden();

    expect($employee->fresh()->is_active)->toBeTrue();
})->with([Role::PHYSICIAN, Role::DENTIST]);

it('treats adding a first email as an account change', function () {
    Notification::fake();
    $student = Student::create([
        'student_number' => 202605009,
        'first_name' => 'Walk',
        'last_name' => 'In',
        'password' => Hash::make('x'),
        'must_change_password' => true,
    ]);
    $payload = ['first_name' => 'Walk', 'last_name' => 'In', 'email' => 'walk.in@example.com', 'is_active' => true];

    $this->actingAs(staffUser(Role::PHYSICIAN))
        ->patch(route('patient.management.update', pcrRef($student)), $payload)
        ->assertForbidden();
    expect($student->fresh()->email)->toBeNull();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('patient.management.update', pcrRef($student)), $payload)
        ->assertSessionHasNoErrors();
    expect($student->fresh()->email)->toBe('walk.in@example.com');
    // No previous address, so no change notice to send.
    Notification::assertNothingSent();
});

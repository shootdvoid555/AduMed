<?php

use App\Models\ClinicStaff;
use App\Models\Student;
use App\Support\Auth\PasswordPolicy;
use App\Support\Auth\PwnedPasswordsVerifier;
use App\Support\PatientProfileSetup;
use App\Support\Rbac\Role;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;

function policyStudent(int $number = 202609000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Policy',
        'last_name' => 'Student',
        'email' => "policy{$number}@example.com",
        'password' => Hash::make('old-password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
        'must_change_password' => false,
    ]);
}

function policyPasses(string $password): bool
{
    return Validator::make(
        ['password' => $password, 'password_confirmation' => $password],
        ['password' => ['required', 'string', PasswordPolicy::rule(), 'confirmed']],
    )->passes();
}

/** Use the real verifier against a faked HTTP client. */
function usePwnedVerifier(): void
{
    app()->instance(UncompromisedVerifier::class, new PwnedPasswordsVerifier(app(HttpFactory::class), PwnedPasswordsVerifier::TIMEOUT_SECONDS));
}

function pwnedSuffixLine(string $password, int $count = 42): string
{
    return substr(strtoupper(sha1($password)), 5).':'.$count;
}

/*
 * Every flow that sets a password, each as fn (string $password): TestResponse.
 * The rule they share is the point: a password one flow rejects, all reject.
 */
dataset('password flows', [
    'staff changes own password' => [function (string $password): TestResponse {
        return test()->actingAs(staffUser())->put(route('password.update'), [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }],
    'admin sets a staff password' => [function (string $password): TestResponse {
        $target = ClinicStaff::where('user_id', staffUser(Role::NURSE)->id)->firstOrFail();

        return test()->actingAs(staffUser(Role::SUPER_ADMIN))->patch(route('staff.management.password.reset', $target), [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }],
    'staff sets a patient password' => [function (string $password): TestResponse {
        $student = policyStudent();

        return test()->actingAs(staffUser())->patch(route('patient.management.password.reset', ['type' => 'student', 'id' => $student->getKey()]), [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }],
    'patient changes password from account' => [function (string $password): TestResponse {
        return test()->actingAs(policyStudent(), 'student')
            ->withSession(['patient_password_reset.logged_in_verified_at' => now()])
            ->put(route('student.account.password'), [
                'password' => $password,
                'password_confirmation' => $password,
            ]);
    }],
    'patient resets forgotten password' => [function (string $password): TestResponse {
        $student = policyStudent();

        return test()->withSession([
            'patient_password_reset.verified_type' => 'student',
            'patient_password_reset.verified_number' => $student->getKey(),
            'patient_password_reset.verified_at' => now(),
        ])->post(route('patient.password.reset.store'), [
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }],
]);

it('accepts a valid password in every flow', function (Closure $submit) {
    $submit('correct-horse-9')->assertSessionHasNoErrors();
})->with('password flows');

it('keeps the 8-character minimum in every flow', function (Closure $submit) {
    $submit('short-7')->assertSessionHasErrors('password');
})->with('password flows');

it('rejects a password over 72 bytes in every flow', function (Closure $submit) {
    $submit(str_repeat('a', 73))->assertSessionHasErrors('password');
})->with('password flows');

it('rejects a compromised password in every flow', function (Closure $submit) {
    usePwnedVerifier();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response(pwnedSuffixLine('correct-horse-9'))]);

    $submit('correct-horse-9')->assertSessionHasErrors('password');
})->with('password flows');

it('uses the same rule for patient activation and profile completion', function () {
    $rules = PatientProfileSetup::rules(policyStudent());

    expect($rules['password'])->toContain('confirmed')
        ->and(collect($rules['password'])->contains(fn ($rule) => $rule instanceof Password))->toBeTrue();

    $validate = fn (string $password) => Validator::make(
        ['password' => $password, 'password_confirmation' => $password],
        ['password' => $rules['password']],
    )->passes();

    expect($validate('correct-horse-9'))->toBeTrue()
        ->and($validate('short-7'))->toBeFalse()
        ->and($validate(str_repeat('a', 73)))->toBeFalse();
});

it('draws the line at exactly 8 characters', function () {
    expect(policyPasses('1234567'))->toBeFalse()
        ->and(policyPasses('12345678'))->toBeTrue();
});

it('counts bytes, not characters, against the bcrypt limit', function () {
    // "é" is 2 bytes in UTF-8, "😀" is 4.
    expect(policyPasses(str_repeat('a', 72)))->toBeTrue()
        ->and(policyPasses(str_repeat('a', 73)))->toBeFalse()
        ->and(policyPasses(str_repeat('é', 36)))->toBeTrue()   // 36 chars, 72 bytes
        ->and(policyPasses(str_repeat('é', 37)))->toBeFalse()  // 37 chars, 74 bytes
        ->and(policyPasses(str_repeat('😀', 18)))->toBeTrue()  // 18 chars, 72 bytes
        ->and(policyPasses(str_repeat('😀', 18).'a'))->toBeFalse()
        ->and(policyPasses('pässwörd-ñandú'))->toBeTrue();
});

it('still requires the confirmation to match', function () {
    expect(Validator::make(
        ['password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-0'],
        ['password' => ['required', 'string', PasswordPolicy::rule(), 'confirmed']],
    )->passes())->toBeFalse();
});

it('still requires the current password for a staff change', function () {
    $user = staffUser();

    $this->actingAs($user)->put(route('password.update'), [
        'current_password' => 'wrong-password',
        'password' => 'correct-horse-9',
        'password_confirmation' => 'correct-horse-9',
    ])->assertSessionHasErrors('current_password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('sends only a 5-character hash prefix to Pwned Passwords', function () {
    usePwnedVerifier();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    expect(policyPasses('correct-horse-9'))->toBeTrue();

    $prefix = substr(strtoupper(sha1('correct-horse-9')), 0, 5);
    Http::assertSent(fn ($request) => $request->url() === "https://api.pwnedpasswords.com/range/{$prefix}"
        && $request->hasHeader('Add-Padding'));
});

it('does not consult Pwned Passwords for a password the length rules already reject', function () {
    usePwnedVerifier();
    Http::fake();

    expect(policyPasses('short-7'))->toBeFalse()
        ->and(policyPasses(str_repeat('a', 73)))->toBeFalse();

    Http::assertNothingSent();
});

it('fails open, logging no password data, when Pwned Passwords is unreachable', function () {
    usePwnedVerifier();
    Http::fake(['api.pwnedpasswords.com/*' => fn () => throw new ConnectionException('cURL error 28 for https://api.pwnedpasswords.com/range/ABCDE')]);
    Log::spy();

    expect(policyPasses('correct-horse-9'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) {
        $logged = $message.json_encode($context);

        return ! str_contains($logged, 'correct-horse-9')
            && ! str_contains($logged, substr(strtoupper(sha1('correct-horse-9')), 0, 5))
            && ! str_contains($logged, 'pwnedpasswords.com/range');
    });
    Log::shouldNotHaveReceived('error');
});

it('fails open on an error response from Pwned Passwords', function () {
    usePwnedVerifier();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);
    Log::spy();

    expect(policyPasses('correct-horse-9'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once()->with('Pwned Passwords check skipped: unexpected response.', ['status' => 503]);
});

it('lets a patient reset a password end to end during a Pwned Passwords outage', function () {
    usePwnedVerifier();
    Http::fake(['api.pwnedpasswords.com/*' => fn () => throw new ConnectionException('timed out')]);
    $student = policyStudent();

    $this->withSession([
        'patient_password_reset.verified_type' => 'student',
        'patient_password_reset.verified_number' => $student->getKey(),
        'patient_password_reset.verified_at' => now(),
    ])->post(route('patient.password.reset.store'), [
        'password' => 'correct-horse-9',
        'password_confirmation' => 'correct-horse-9',
    ])->assertSessionHasNoErrors()->assertRedirect(route('patient.login'));

    expect(Hash::check('correct-horse-9', $student->fresh()->password))->toBeTrue();
});

it('registers the short-timeout verifier and the shared default outside tests', function () {
    // TestCase swaps in a pass-through verifier; resolve the app's own binding.
    app()->forgetInstance(UncompromisedVerifier::class);

    expect(app(UncompromisedVerifier::class))->toBeInstanceOf(PwnedPasswordsVerifier::class)
        ->and(Password::defaults()->appliedRules())
        ->toMatchArray(['min' => PasswordPolicy::MIN_LENGTH, 'uncompromised' => true]);
});

it('gives the registered verifier a 3-second total timeout, not the stock 30', function () {
    app()->forgetInstance(UncompromisedVerifier::class);

    // Protected on NotPwnedVerifier and passed to ->timeout(), which Guzzle's
    // curl handler applies as CURLOPT_TIMEOUT_MS: connect and read included.
    $timeout = (new ReflectionProperty(PwnedPasswordsVerifier::class, 'timeout'))
        ->getValue(app(UncompromisedVerifier::class));

    expect($timeout)->toBe(3);
});

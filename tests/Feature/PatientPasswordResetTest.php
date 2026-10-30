<?php

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientPasswordResetCodeNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function resetStudent(int $number = 202602000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Reset',
        'last_name' => 'Student',
        'email' => "reset{$number}@example.com",
        'password' => Hash::make('old-password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
    ]);
}

function resetEmployee(int $number = 2026020001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Reset',
        'last_name' => 'Employee',
        'email' => "reset{$number}@example.com",
        'password' => Hash::make('old-password'),
        'birthdate' => '1990-01-01',
        'department_id' => departmentId('Registrar'),
    ]);
}

it('shows the forgot password page', function () {
    $this->get(route('patient.password.request'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('PatientAuth/ForgotPassword'));
});

it('generates and sends a code when requesting password reset', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), [
        'email' => $student->email,
    ])
        ->assertRedirect(route('patient.password.verify'))
        ->assertSessionHas('patient_password_reset.email', $student->email);

    Notification::assertSentTo($student, PatientPasswordResetCodeNotification::class);
});

it('returns generic response for unknown email to prevent enumeration', function () {
    Notification::fake();

    $response = $this->post(route('patient.password.email'), [
        'email' => 'unknown@example.com',
    ]);

    $response
        ->assertRedirect(route('patient.password.verify'))
        ->assertSessionHas('patient_password_reset.email', 'unknown@example.com');

    // Verify that there are no database records for non-existent email
    $records = \DB::table('patient_password_reset_codes')
        ->where('patient_type', 'student')
        ->orWhere('patient_type', 'employee')
        ->count();

    expect($records)->toBe(0);
});

it('shows the verification page when email is in session', function () {
    $this->post(route('patient.password.email'), ['email' => 'test@example.com']);

    $this->get(route('patient.password.verify'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('PatientAuth/VerifyCode')
            ->where('email', 'test@example.com'));
});

it('redirects to forgot password if email is not in session', function () {
    $this->get(route('patient.password.verify'))
        ->assertRedirect(route('patient.password.request'));
});

it('verifies a correct code and allows password reset', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    Notification::assertSentTo($student, PatientPasswordResetCodeNotification::class, function ($notification) {
        $this->code = $notification->code;
        return true;
    });

    $this->post(route('patient.password.verify.store'), [
        'code' => $this->code,
    ])
        ->assertRedirect(route('patient.password.reset'))
        ->assertSessionHas('patient_password_reset.verified_type', 'student')
        ->assertSessionHas('patient_password_reset.verified_number', $student->student_number);
});

it('rejects an incorrect code', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    $this->post(route('patient.password.verify.store'), [
        'code' => 'INVALID',
    ])
        ->assertSessionHasErrors('code');
});

it('rejects an expired code', function () {
    Notification::fake();

    $student = resetStudent();

    // Manually insert an expired code
    $this->post(route('patient.password.email'), ['email' => $student->email]);

    // Set the code to expired
    $codeRecord = \DB::table('patient_password_reset_codes')
        ->where('patient_type', 'student')
        ->where('patient_number', $student->student_number)
        ->latest('id')
        ->first();

    \DB::table('patient_password_reset_codes')
        ->where('id', $codeRecord->id)
        ->update(['expires_at' => now()->subMinutes(1)]);

    $this->post(route('patient.password.verify.store'), [
        'code' => 'ANYCODE',
    ])
        ->assertSessionHasErrors('code');
});

it('prevents code reuse after successful verification', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    $codeRecord = \DB::table('patient_password_reset_codes')
        ->where('patient_type', 'student')
        ->where('patient_number', $student->student_number)
        ->latest('id')
        ->first();

    $code = null;
    Notification::assertSentTo($student, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    // Use the code successfully
    $this->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertRedirect(route('patient.password.reset'));

    // Try to use it again
    $this->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertSessionHasErrors('code');
});

it('allows resending a code with rate limiting', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    // First resend should redirect back
    $this->post(route('patient.password.resend'))
        ->assertRedirect();

    // Second resend within 60 seconds should fail with error
    $this->post(route('patient.password.resend'))
        ->assertSessionHasErrors('code');
});

it('shows the reset password page after verification', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    $code = null;
    Notification::assertSentTo($student, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    $this->post(route('patient.password.verify.store'), ['code' => $code]);

    $this->get(route('patient.password.reset'))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('PatientAuth/ResetPassword'));
});

it('completes password reset after verification', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    $code = null;
    Notification::assertSentTo($student, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    $this->post(route('patient.password.verify.store'), ['code' => $code]);

    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])
        ->assertRedirect(route('patient.login'))
        ->assertSessionHas('status', 'Your password has been reset. Please log in with your new password.');

    $student->refresh();

    expect(Hash::check('new-secure-password', $student->password))->toBeTrue();
});

it('rejects password reset without prior verification', function () {
    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])
        ->assertRedirect(route('patient.password.request'));
});

/** Request and redeem a code for this patient, leaving the session verified. */
function verifyResetFor($test, Student|Employee $patient): void
{
    Notification::fake();

    $test->post(route('patient.password.email'), ['email' => $patient->email]);

    $code = null;
    Notification::assertSentTo($patient, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    $test->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertRedirect(route('patient.password.reset'));
}

it('expires verification after 15 minutes', function (string $type) {
    $patient = $type === 'student' ? resetStudent() : resetEmployee();
    verifyResetFor($this, $patient);

    $this->travel(16)->minutes();

    $this->get(route('patient.password.reset'))
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHas('status', 'Your verification has expired. Please start over.');

    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])
        ->assertRedirect(route('patient.password.request'))
        ->assertSessionHas('status', 'Your verification has expired. Please start over.');

    expect(Hash::check('old-password', $patient->refresh()->password))->toBeTrue();
})->with(['student', 'employee']);

it('still honours a verification just inside 15 minutes', function () {
    $student = resetStudent();
    verifyResetFor($this, $student);

    $this->travel(14)->minutes();

    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertRedirect(route('patient.login'));

    expect(Hash::check('new-secure-password', $student->refresh()->password))->toBeTrue();
});

it('does not let a verified session reset the password twice', function () {
    $student = resetStudent();
    verifyResetFor($this, $student);

    $this->post(route('patient.password.reset.store'), [
        'password' => 'first-new-password',
        'password_confirmation' => 'first-new-password',
    ])->assertRedirect(route('patient.login'));

    $this->assertFalse(session()->has('patient_password_reset'));

    $this->get(route('patient.password.reset'))->assertRedirect(route('patient.password.request'));
    $this->post(route('patient.password.reset.store'), [
        'password' => 'second-new-password',
        'password_confirmation' => 'second-new-password',
    ])->assertRedirect(route('patient.password.request'));

    expect(Hash::check('first-new-password', $student->refresh()->password))->toBeTrue();
});

it('allows a fresh verification after a completed reset', function () {
    $student = resetStudent();
    verifyResetFor($this, $student);
    $this->post(route('patient.password.reset.store'), [
        'password' => 'first-new-password',
        'password_confirmation' => 'first-new-password',
    ]);

    $this->travel(2)->minutes(); // past the code-issue cooldown
    verifyResetFor($this, $student);

    $this->post(route('patient.password.reset.store'), [
        'password' => 'second-new-password',
        'password_confirmation' => 'second-new-password',
    ])->assertRedirect(route('patient.login'));

    expect(Hash::check('second-new-password', $student->refresh()->password))->toBeTrue();
});

it('moves to a new session id after a reset', function () {
    $student = resetStudent();
    verifyResetFor($this, $student);
    $before = session()->getId();

    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertRedirect(route('patient.login'));

    expect(session()->getId())->not->toBe($before);
});

it('prevents verification code attempts from exceeding limit', function () {
    Notification::fake();

    $student = resetStudent();

    $this->post(route('patient.password.email'), ['email' => $student->email]);

    // Try 5 wrong codes (after 5 failed attempts, the 6th will be rejected)
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('patient.password.verify.store'), [
            'code' => 'WRONG'.str_pad($i, 1, '0'),
        ])->assertSessionHasErrors('code');
    }

    // The 6th attempt should also fail (too many attempts)
    $this->post(route('patient.password.verify.store'), [
        'code' => 'ANOTHER',
    ])->assertSessionHasErrors('code');
});

it('allows employee password reset', function () {
    Notification::fake();

    $employee = resetEmployee();

    $this->post(route('patient.password.email'), ['email' => $employee->email])
        ->assertRedirect(route('patient.password.verify'));

    $code = null;
    Notification::assertSentTo($employee, PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    $this->post(route('patient.password.verify.store'), ['code' => $code])
        ->assertRedirect(route('patient.password.reset'))
        ->assertSessionHas('patient_password_reset.verified_type', 'employee');

    $this->post(route('patient.password.reset.store'), [
        'password' => 'new-employee-password',
        'password_confirmation' => 'new-employee-password',
    ])
        ->assertRedirect(route('patient.login'));

    $employee->refresh();

    expect(Hash::check('new-employee-password', $employee->password))->toBeTrue();
});

it('keeps signed-in clinic staff out of the patient forgot password flow', function () {
    $this->actingAs(\App\Models\User::factory()->create());

    $this->get(route('patient.password.request'))->assertRedirect();
    $this->post(route('patient.password.email'), ['email' => 'anyone@example.com'])->assertRedirect();
    $this->get(route('patient.password.verify'))->assertRedirect();
    $this->get(route('patient.password.reset'))->assertRedirect();
});

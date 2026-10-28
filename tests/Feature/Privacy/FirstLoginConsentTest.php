<?php

use App\Models\PrivacyConsent;
use App\Models\Student;
use App\Support\PrivacyPolicy;
use Illuminate\Support\Facades\Hash;

function consentTestStudent(int $number = 202610000, bool $mustChange = true): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Consent',
        'last_name' => 'Student',
        'email' => "consent{$number}@example.com",
        'password' => Hash::make('initial-pass'),
        'birthdate' => '2000-01-01',
        'must_change_password' => $mustChange,
    ]);
}

function consentFirstLoginSubmission(array $overrides = []): array
{
    return array_merge([
        'current_password' => 'initial-pass',
        'first_name' => 'Consent',
        'last_name' => 'Student',
        'birthdate' => '2000-01-01',
        'email' => 'consent202610000@example.com',
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
        'verified' => true,
        'privacy_consent' => true,
    ], $overrides);
}

it('requires privacy_consent to be accepted on the required-password-change screen', function () {
    $student = consentTestStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', consentFirstLoginSubmission(['privacy_consent' => false]))
        ->assertSessionHasErrors('privacy_consent');

    expect($student->fresh()->must_change_password)->toBeTrue();
    expect(PrivacyPolicy::hasConsented($student->fresh()))->toBeFalse();
});

it('records consent in the same transaction as the password change', function () {
    $student = consentTestStudent();

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', consentFirstLoginSubmission())
        ->assertRedirect(route('student.home'));

    $student->refresh();
    expect($student->must_change_password)->toBeFalse();
    expect(PrivacyPolicy::hasConsented($student))->toBeTrue();

    $row = PrivacyConsent::where('patient_type', 'student')
        ->where('patient_number', $student->student_number)
        ->where('policy_version', PrivacyPolicy::VERSION)
        ->first();

    expect($row)->not->toBeNull();
    expect($row->ip_address)->not->toBeNull();
});

it('rolls back the password change if consent was not accepted, leaving the account pending', function () {
    $student = consentTestStudent();
    $passwordBefore = $student->password;

    $this->actingAs($student, 'student')
        ->post('/student/profile/complete', consentFirstLoginSubmission(['privacy_consent' => false]));

    $student->refresh();
    expect($student->password)->toBe($passwordBefore)
        ->and($student->must_change_password)->toBeTrue();
});

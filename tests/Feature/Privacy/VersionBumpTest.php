<?php

use App\Models\PrivacyConsent;
use App\Models\Student;
use App\Support\PrivacyPolicy;
use Illuminate\Support\Facades\Hash;

it('does not count consent given for an older policy version as current', function () {
    $student = Student::query()->create([
        'student_number' => 202612000,
        'first_name' => 'Old',
        'last_name' => 'Consent',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);

    PrivacyConsent::create([
        'patient_type' => 'student',
        'patient_number' => $student->student_number,
        'policy_version' => '0.9',
        'accepted_at' => now()->subYear(),
        'ip_address' => '127.0.0.1',
    ]);

    expect(PrivacyPolicy::hasConsented($student))->toBeFalse();

    $this->actingAs($student, 'student');
    // The global test convenience grants current-version consent; drop it so
    // only the stale 0.9 row above is left on the account.
    PrivacyConsent::where('policy_version', PrivacyPolicy::VERSION)->delete();

    $this->get(route('student.home'))->assertRedirect(route('patient.privacy-consent.show'));
});

it('lets a patient hold consent rows for more than one policy version', function () {
    $student = Student::query()->create([
        'student_number' => 202612001,
        'first_name' => 'Repeat',
        'last_name' => 'Consent',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);

    PrivacyConsent::create([
        'patient_type' => 'student',
        'patient_number' => $student->student_number,
        'policy_version' => '0.9',
        'accepted_at' => now()->subYear(),
        'ip_address' => '127.0.0.1',
    ]);

    PrivacyPolicy::record($student, '127.0.0.1');

    expect(PrivacyConsent::where('patient_number', $student->student_number)->count())->toBe(2);
    expect(PrivacyPolicy::hasConsented($student))->toBeTrue();
});

<?php

use App\Models\PrivacyConsent;
use App\Models\Student;
use App\Support\PrivacyPolicy;
use Illuminate\Support\Facades\Hash;

function gateStudent(int $number = 202611000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Gate',
        'last_name' => 'Student',
        'email' => "gate{$number}@example.com",
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);
}

it('redirects an already-activated patient with no current consent to the consent page', function () {
    $student = gateStudent();

    $this->actingAs($student, 'student');
    // actingAs grants tacit consent for every other test's convenience; drop
    // it here to exercise the real gate.
    PrivacyConsent::query()->delete();

    $this->get(route('student.home'))->assertRedirect(route('patient.privacy-consent.show'));
});

it('lets the patient through once they accept on the consent page', function () {
    $student = gateStudent(202611001);

    $this->actingAs($student, 'student');
    PrivacyConsent::query()->delete();

    $this->get(route('student.home'))->assertRedirect(route('patient.privacy-consent.show'));

    $this->post(route('patient.privacy-consent.store'), ['privacy_consent' => true])
        ->assertRedirect(route('student.home'));

    expect(PrivacyPolicy::hasConsented($student->fresh()))->toBeTrue();
    $this->get(route('student.home'))->assertOk();
});

it('requires the checkbox to be ticked on the consent page', function () {
    $student = gateStudent(202611002);

    $this->actingAs($student, 'student');
    PrivacyConsent::query()->delete();

    $this->post(route('patient.privacy-consent.store'), ['privacy_consent' => false])
        ->assertSessionHasErrors('privacy_consent');

    expect(PrivacyPolicy::hasConsented($student->fresh()))->toBeFalse();
});

it('exempts logout and the privacy policy page from the gate', function () {
    $student = gateStudent(202611003);

    $this->actingAs($student, 'student');
    PrivacyConsent::query()->delete();

    $this->get(route('privacy-policy'))->assertOk();
    $this->post(route('patient.logout'))->assertRedirect(route('patient.login'));
});

it('does not gate a patient still mid first login', function () {
    $student = Student::query()->create([
        'student_number' => 202611004,
        'first_name' => 'Still',
        'last_name' => 'Pending',
        'password' => Hash::make('password'),
        'must_change_password' => true,
    ]);

    $this->actingAs($student, 'student')
        ->get(route('student.profile.complete'))
        ->assertOk();
});

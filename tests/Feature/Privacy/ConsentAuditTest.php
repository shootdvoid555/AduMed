<?php

use App\Models\AuditLog;
use App\Models\Student;
use App\Support\PrivacyPolicy;
use Illuminate\Support\Facades\Hash;

it('audits consent without leaking the patient name or number', function () {
    $student = Student::query()->create([
        'student_number' => 202613000,
        'first_name' => 'Audited',
        'last_name' => 'Patient',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);

    PrivacyPolicy::record($student, '127.0.0.1');

    $row = AuditLog::where('action', AuditLog::PRIVACY_CONSENT_ACCEPTED)->latest('id')->first();

    expect($row)->not->toBeNull();
    expect($row->changes['patient_type'])->toBe('student');
    expect($row->changes['policy_version'])->toBe(PrivacyPolicy::VERSION);

    $encoded = json_encode($row->changes);
    expect($encoded)->not->toContain('Audited')
        ->and($encoded)->not->toContain('Patient')
        ->and($encoded)->not->toContain('202613000');
});

it('does not write a second audit row when consent for the same version already exists', function () {
    $student = Student::query()->create([
        'student_number' => 202613001,
        'first_name' => 'Repeat',
        'last_name' => 'Patient',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);

    PrivacyPolicy::record($student, '127.0.0.1');
    PrivacyPolicy::record($student, '127.0.0.1');

    expect(AuditLog::where('action', AuditLog::PRIVACY_CONSENT_ACCEPTED)->count())->toBe(1);
});

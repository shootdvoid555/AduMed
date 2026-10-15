<?php

use App\Models\PatientMedicalInfo;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Covers app/Models/PatientMedicalInfo.php's `symptoms` encrypted cast (see
 * database/migrations/2026_10_16_000000_encrypt_patient_medical_infos_symptoms.php).
 * medical_condition/severity_level are deliberately not covered here — they
 * remain unencrypted pending the OutbreakAnalyticsService PHP-aggregation
 * refactor (see the audit plan), so this file only asserts about symptoms.
 */
function makeSymptomsTestStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
    ]);
}

it('round-trips symptoms through the encrypted cast', function () {
    $student = makeSymptomsTestStudent(910001);

    $info = PatientMedicalInfo::create([
        'student_number' => $student->student_number,
        'medical_condition' => 'Influenza',
        'symptoms' => 'Fever, cough, and body aches for two days.',
        'severity_level' => 'moderate',
    ]);

    $fresh = PatientMedicalInfo::find($info->id);

    expect($fresh->symptoms)->toBe('Fever, cough, and body aches for two days.');
});

it('never stores symptoms as plaintext at rest', function () {
    $student = makeSymptomsTestStudent(910002);

    $plaintext = 'Severe abdominal pain with nausea and vomiting.';

    $info = PatientMedicalInfo::create([
        'student_number' => $student->student_number,
        'symptoms' => $plaintext,
    ]);

    $raw = DB::table('patient_medical_infos')->where('id', $info->id)->first();

    expect($raw->symptoms)
        ->not->toBeNull()
        ->not->toBe($plaintext)
        ->and(str_contains((string) $raw->symptoms, 'abdominal'))->toBeFalse();
});

it('handles a null symptoms value without error', function () {
    $student = makeSymptomsTestStudent(910003);

    $info = PatientMedicalInfo::create([
        'student_number' => $student->student_number,
    ]);

    $fresh = PatientMedicalInfo::find($info->id);

    expect($fresh->symptoms)->toBeNull();

    $raw = DB::table('patient_medical_infos')->where('id', $info->id)->first();
    expect($raw->symptoms)->toBeNull();
});

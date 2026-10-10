<?php

/**
 * CHARACTERIZATION TESTS — document current behavior only.
 *
 * These tests record the exact fields ClinicalTriageController::getMedicalHistory
 * returns today for every nonempty combination of clinical_triage,
 * consultation_dispensing, and odontogram (role defaults and per-staff
 * overrides), plus the no-permission case. They do NOT assert that any of
 * this is the approved access policy. See PRIVACY_POLICY_DECISIONS.md
 * (AD-06) for the open decision on which fields each combination should be
 * permitted to see.
 *
 * Once that decision is approved, the tests below documenting full,
 * unfiltered access for a combination that should be restricted must be
 * replaced with an enforcement test for the approved field set — not left
 * in place as a stand-in for policy.
 */

use App\Models\ClinicStaffPermission;
use App\Models\DentalRecord;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;

function historyStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'HistoryChar',
        'last_name' => 'Student'.$number,
        'password' => 'password',
        'college_id' => collegeId('College of History'),
        'department' => 'Characterization',
        'is_enrolled' => true,
    ]);
}

/** A staff account with exactly the given permission keys, via per-staff overrides on a role that otherwise has none of them. */
function staffWithEffectivePermissions(array $permissionKeys): \App\Models\User
{
    // Super Admin would already hold all three by role default, which would
    // make the test meaningless for isolating the permission check itself —
    // Dentist holds only `odontogram` by default, so overrides are used to
    // grant/revoke relative to that baseline and exercise effective
    // permissions rather than role defaults alone.
    $staff = staffUser(Role::DENTIST);

    foreach ([Permission::CLINICAL_TRIAGE, Permission::CONSULTATION_DISPENSING, Permission::ODONTOGRAM] as $key) {
        ClinicStaffPermission::create([
            'clinic_staff_id' => $staff->clinicStaff->id,
            'permission_key' => $key,
            'granted' => in_array($key, $permissionKeys, true),
        ]);
    }

    return $staff;
}

function seedHistoryFixtures(int $studentNumber): void
{
    StudentAppointment::create([
        'student_number' => $studentNumber,
        'appointment_date' => now()->subDay(),
        'appointment_type' => 'General',
        'chief_complaint' => 'Persistent headache',
        'status' => 'completed',
        'consultation_vitals' => ['temperature' => '37.8'],
        'consultation_symptoms' => [['body_region' => 'Head', 'symptoms' => ['Headache']]],
        'additional_notes' => 'Advised rest and hydration.',
    ]);

    DentalRecord::create([
        'student_number' => $studentNumber,
        'chart' => ['tooth_11' => 'caries'],
        'submitted_by' => 'Characterization Fixture',
    ]);
}

$combinations = [
    'clinical_triage only' => [Permission::CLINICAL_TRIAGE],
    'consultation_dispensing only' => [Permission::CONSULTATION_DISPENSING],
    'odontogram only' => [Permission::ODONTOGRAM],
    'clinical_triage + consultation_dispensing' => [Permission::CLINICAL_TRIAGE, Permission::CONSULTATION_DISPENSING],
    'clinical_triage + odontogram' => [Permission::CLINICAL_TRIAGE, Permission::ODONTOGRAM],
    'consultation_dispensing + odontogram' => [Permission::CONSULTATION_DISPENSING, Permission::ODONTOGRAM],
    'all three' => [Permission::CLINICAL_TRIAGE, Permission::CONSULTATION_DISPENSING, Permission::ODONTOGRAM],
];

foreach ($combinations as $label => $keys) {
    it("[characterization] {$label} currently receives the full unfiltered medical-history payload, including general and dental entries", function () use ($keys) {
        $student = historyStudent(900200 + array_sum(array_map('strlen', $keys)));
        seedHistoryFixtures($student->student_number);

        $staff = staffWithEffectivePermissions($keys);

        $response = test()->actingAs($staff)
            ->getJson(route('clinical.patient.history', ['patientId' => $student->student_number]))
            ->assertOk();

        $history = $response->json();

        // CHARACTERIZATION ONLY — every combination above that holds at
        // least one qualifying permission currently receives the same full
        // payload (general appointment fields: vitals, symptoms, notes, plus
        // the dental chart), regardless of which specific permission(s) are
        // held. This is the uniform-OR-check behavior PRIVACY_POLICY_DECISIONS.md
        // (AD-06) asks the clinical director to evaluate per combination —
        // this test does not assert any of it is appropriate.
        $general = collect($history)->firstWhere('category', 'general');
        $dental = collect($history)->firstWhere('category', 'dental');

        expect($general)->not->toBeNull();
        expect($general['vitals'])->not->toBeNull();
        expect($general['symptoms'])->not->toBeNull();
        expect($general['additional_notes'])->toBe('Advised rest and hydration.');

        expect($dental)->not->toBeNull();
        expect($dental['dental_chart'])->toBe(['tooth_11' => 'caries']);
    });
}

it('[characterization] an account with none of the three permissions is denied access to medical history', function () {
    $student = historyStudent(900299);
    seedHistoryFixtures($student->student_number);

    // Nurse-role account with every qualifying permission explicitly revoked.
    $staff = staffWithEffectivePermissions([]);

    test()->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => $student->student_number]))
        ->assertForbidden();
});

it('[characterization] dental-chart history is present in the response for every permission combination that is granted access, including odontogram-only', function () {
    $student = historyStudent(900300);
    seedHistoryFixtures($student->student_number);

    $staff = staffWithEffectivePermissions([Permission::ODONTOGRAM]);

    $history = test()->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => $student->student_number]))
        ->assertOk()
        ->json();

    // Regression-relevant: this is the one field every future policy option
    // must keep returning for the odontogram workflow, per
    // PRIVACY_POLICY_DECISIONS.md (AD-06) — unlike the general-category
    // assertions above, this one documents behavior that should NOT change.
    $dental = collect($history)->firstWhere('category', 'dental');
    expect($dental)->not->toBeNull();
    expect($dental['dental_chart'])->toBe(['tooth_11' => 'caries']);
});

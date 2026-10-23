<?php

use App\Models\BodyRegion;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\Symptom;
use App\Models\User;
use App\Support\Rbac\Role;

function symptomValidationStaff(): User
{
    $user = User::create(['name' => 'Dr. House', 'email' => 'symptom.validation@example.com', 'password' => 'password']);
    // storeConsultation requires consultation_dispensing, not clinical_triage.
    ClinicStaff::create(['user_id' => $user->id, 'role' => Role::SUPER_ADMIN, 'is_active' => true]);

    return $user;
}

function symptomValidationStudent(): Student
{
    return Student::firstOrCreate(['student_number' => 20249001], [
        'first_name' => 'Rey', 'last_name' => 'Santos', 'password' => 'password',
        'college_id' => collegeId('College of Science'), 'department' => 'Biology', 'is_enrolled' => true,
    ]);
}

it('accepts a symptom that is explicitly linked to the submitted region', function () {
    $staff = symptomValidationStaff();
    $student = symptomValidationStudent();
    $head = BodyRegion::where('key', 'head')->first();
    $symptom = Symptom::create(['name' => 'Headache', 'normalized_name' => 'headache']);
    $symptom->bodyRegions()->attach($head);

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'symptom_assessments' => [['body_region' => 'Head', 'symptoms' => [$symptom->id]]],
            'follow_up_plan' => ['requires_follow_up' => false],
        ])
        ->assertCreated();
});

it('accepts a systemic symptom regardless of the submitted region', function () {
    $staff = symptomValidationStaff();
    $student = symptomValidationStudent();
    $symptom = Symptom::create(['name' => 'Fever', 'normalized_name' => 'fever', 'is_systemic' => true]);

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'symptom_assessments' => [['body_region' => 'Chest', 'symptoms' => [$symptom->id]]],
            'follow_up_plan' => ['requires_follow_up' => false],
        ])
        ->assertCreated();
});

it('rejects a symptom not applicable to the submitted region', function () {
    $staff = symptomValidationStaff();
    $student = symptomValidationStudent();
    $chest = BodyRegion::where('key', 'chest')->first();
    $symptom = Symptom::create(['name' => 'Coughing', 'normalized_name' => 'coughing']);
    $symptom->bodyRegions()->attach($chest);

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'symptom_assessments' => [['body_region' => 'Head', 'symptoms' => [$symptom->id]]],
            'follow_up_plan' => ['requires_follow_up' => false],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('symptom_assessments');
});

it('rejects an inactive symptom even if it was previously applicable', function () {
    $staff = symptomValidationStaff();
    $student = symptomValidationStudent();
    $head = BodyRegion::where('key', 'head')->first();
    $symptom = Symptom::create(['name' => 'Headache', 'normalized_name' => 'headache', 'is_active' => false]);
    $symptom->bodyRegions()->attach($head);

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'symptom_assessments' => [['body_region' => 'Head', 'symptoms' => [$symptom->id]]],
            'follow_up_plan' => ['requires_follow_up' => false],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('symptom_assessments');
});

it('rejects a symptom id that does not exist in the catalog', function () {
    $staff = symptomValidationStaff();
    $student = symptomValidationStudent();

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'symptom_assessments' => [['body_region' => 'Head', 'symptoms' => [999999]]],
            'follow_up_plan' => ['requires_follow_up' => false],
        ])
        ->assertStatus(422);
});

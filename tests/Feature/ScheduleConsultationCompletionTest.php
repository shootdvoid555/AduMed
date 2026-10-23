<?php

use App\Models\BodyRegion;
use App\Models\ClinicStaff;
use App\Models\DentalRecord;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\Symptom;
use App\Models\User;
use App\Support\Rbac\Role;

function completionStaff(?string $branch = null): User
{
    $user = User::create(['name' => 'Dr. Who', 'email' => 'dr.who@example.com', 'password' => 'password']);
    ClinicStaff::create([
        'user_id' => $user->id,
        'role' => Role::SUPER_ADMIN,
        'is_active' => true,
        'clinic_branch' => $branch,
    ]);

    return $user;
}

function completionAppointment(string $type = 'General', array $overrides = []): StudentAppointment
{
    Student::firstOrCreate(['student_number' => 20240001], [
        'first_name' => 'Ana', 'last_name' => 'Cruz', 'password' => 'password',
        'college_id' => collegeId('College of Science'), 'department' => 'Biology', 'is_enrolled' => true,
    ]);

    return StudentAppointment::create([
        'student_number' => 20240001,
        'full_name' => 'Ana Cruz',
        'id_number' => '20240001',
        'scheduled_at' => now()->addDay()->addMinutes(StudentAppointment::count() * 30),
        'appointment_type' => $type,
        'source' => 'online',
        'clinic_branch' => 'Main',
        'status' => 'approved',
        ...$overrides,
    ]);
}

function consultationPayload(int $appointmentId, $patient = 20240001): array
{
    $headache = Symptom::firstOrCreate(
        ['normalized_name' => 'headache'],
        ['name' => 'Headache'],
    );
    $headache->bodyRegions()->syncWithoutDetaching([BodyRegion::where('key', 'head')->first()->id]);

    return [
        'student_id' => $patient,
        'appointment_id' => $appointmentId,
        'symptom_assessments' => [['body_region' => 'Head', 'symptoms' => [$headache->id]]],
        'follow_up_plan' => ['requires_follow_up' => false],
    ];
}

it('completes an online appointment as a tagged general consultation', function () {
    $appt = completionAppointment();

    $this->actingAs(completionStaff())
        ->postJson(route('clinical.consultation.store'), consultationPayload($appt->id))
        ->assertCreated();

    $appt->refresh();
    expect($appt->status)->toBe('completed')
        ->and($appt->consultation_type)->toBe('General Consultation')
        ->and($appt->source)->toBe('online');
});

it('does not duplicate or re-process on retry', function () {
    $appt = completionAppointment();
    $staff = completionStaff();
    $before = StudentAppointment::count();

    $this->actingAs($staff)->postJson(route('clinical.consultation.store'), consultationPayload($appt->id))->assertCreated();
    $this->actingAs($staff)->postJson(route('clinical.consultation.store'), consultationPayload($appt->id))->assertOk();

    expect(StudentAppointment::count())->toBe($before);
});

it('rejects a mismatched patient or a dentist appointment', function () {
    $staff = completionStaff();
    $general = completionAppointment();
    $dental = completionAppointment('Cleaning');

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), consultationPayload($general->id, 99999999))
        ->assertStatus(422);
    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), consultationPayload($dental->id))
        ->assertStatus(422);

    expect($general->fresh()->status)->toBe('approved');
});

it('creates walk-in consultations tagged as walk_in', function () {
    completionAppointment();

    $this->actingAs(completionStaff())
        ->postJson(route('clinical.consultation.store'), [...consultationPayload(0), 'appointment_id' => null])
        ->assertCreated();

    $walkIn = StudentAppointment::whereNull('scheduled_at')->first();
    expect($walkIn->source)->toBe('walk_in')->and($walkIn->consultation_type)->toBe('General Consultation');
});

it('completes a dentist appointment via the odontogram and rejects general ones', function () {
    $staff = completionStaff();
    $dental = completionAppointment('Pasta');
    $general = completionAppointment();

    $this->actingAs($staff)
        ->postJson(route('odontogram.record.store'), ['student_number' => 20240001, 'chart' => ['1' => 'ok'], 'appointment_id' => $dental->id])
        ->assertOk();
    expect($dental->fresh()->status)->toBe('completed')->and(DentalRecord::count())->toBe(1);

    $this->actingAs($staff)
        ->postJson(route('odontogram.record.store'), ['student_number' => 20240001, 'chart' => ['1' => 'x'], 'appointment_id' => $general->id])
        ->assertStatus(422);
    expect($general->fresh()->status)->toBe('approved');
});

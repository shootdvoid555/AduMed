<?php

use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Route;

function followUpRemovalStaff(): User
{
    $user = User::create(['name' => 'Dr. Cruz', 'email' => 'followup.removal@example.com', 'password' => 'password']);
    ClinicStaff::create(['user_id' => $user->id, 'role' => Role::SUPER_ADMIN, 'is_active' => true]);

    return $user;
}

function followUpRemovalStudent(): Student
{
    return Student::firstOrCreate(['student_number' => 20249101], [
        'first_name' => 'Lia', 'last_name' => 'Ramos', 'password' => 'password',
        'college_id' => collegeId('College of Science'), 'department' => 'Biology', 'is_enrolled' => true,
    ]);
}

it('no longer exposes the follow-up resolve endpoint', function () {
    expect(Route::has('clinical.appointment.resolve'))->toBeFalse();
});

it('still links a consultation to its parent appointment and nests it in history', function () {
    $staff = followUpRemovalStaff();
    $student = followUpRemovalStudent();
    $parent = StudentAppointment::create([
        'student_number' => $student->student_number,
        'appointment_date' => now()->subDay(),
        'appointment_type' => 'General',
        'status' => 'approved',
    ]);

    $this->actingAs($staff)
        ->postJson(route('clinical.consultation.store'), [
            'student_id' => $student->student_number,
            'parent_appointment_id' => $parent->id,
        ])
        ->assertCreated();

    $child = StudentAppointment::where('parent_appointment_id', $parent->id)->sole();
    expect($child->follow_up_plan)->toBeNull();

    $history = $this->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => $student->student_number]))
        ->assertOk()
        ->json();

    $row = collect($history)->firstWhere('id', $parent->id);
    expect($row['children'])->toHaveCount(1)
        ->and($row['children'][0]['id'])->toBe($child->id)
        ->and($row['children'][0]['parent_id'])->toBe($parent->id);
});

it('renders a legacy record with a pending follow-up plan without follow-up statuses or fields', function () {
    $staff = followUpRemovalStaff();
    $student = followUpRemovalStudent();
    $legacy = StudentAppointment::create([
        'student_number' => $student->student_number,
        'appointment_date' => now()->subDays(10),
        'appointment_type' => 'General',
        'status' => 'completed',
        'follow_up_plan' => ['requires_follow_up' => true, 'preferred_date' => now()->subDays(3)->toDateString()],
    ]);

    $history = $this->actingAs($staff)
        ->getJson(route('clinical.patient.history', ['patientId' => $student->student_number]))
        ->assertOk()
        ->json();

    $row = collect($history)->firstWhere('id', $legacy->id);
    expect($row['status'])->toBe('resolved')
        ->and($row)->not->toHaveKey('follow_up');

    // The stored plan itself is retained, not rewritten.
    expect($legacy->fresh()->follow_up_plan['requires_follow_up'])->toBeTrue();
});

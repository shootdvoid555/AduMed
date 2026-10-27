<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function diseaseTrendStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function diseaseTrendAppointment(int $studentNumber, ?int $clinicId, CarbonImmutable $when, array $symptoms): StudentAppointment
{
    diseaseTrendStudent($studentNumber);

    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'scheduled_at' => $when,
        'clinic_id' => $clinicId,
        'status' => 'completed',
        'chief_complaint' => implode(', ', $symptoms),
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => $symptoms]],
    ]);
}

function diseaseTrendBranchNurse(string $branch): User
{
    Clinic::firstOrCreate(['name' => $branch.' Clinic']);
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TEST-'.$user->id,
        'role' => Role::NURSE,
        'clinic_branch' => $branch,
        'is_active' => true,
    ]);

    return $user;
}

it('defaults a branch nurse to university-wide counts when no clinic_id is requested', function () {
    $own = Clinic::firstOrCreate(['name' => 'DT-Own Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'DT-Other Clinic']);
    $nurse = diseaseTrendBranchNurse('DT-Own');

    $day = CarbonImmutable::parse('2026-04-10');
    diseaseTrendAppointment(3001, $own->id, $day->setTime(9, 0), ['Cough']);
    diseaseTrendAppointment(3002, $other->id, $day->setTime(10, 0), ['Cough']);

    $this->actingAs($nurse)->get(route('reports.disease-trend', [
        'start_date' => '2026-04-10',
        'end_date' => '2026-04-10',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scopeLabel', 'All Satellites')->where('rows.0.total', 2));
});

it('lets a branch nurse switch to their own branch only, and ignores a request for another branch', function () {
    $own = Clinic::firstOrCreate(['name' => 'DT-Own2 Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'DT-Other2 Clinic']);
    $nurse = diseaseTrendBranchNurse('DT-Own2');

    $day = CarbonImmutable::parse('2026-04-11');
    diseaseTrendAppointment(3003, $own->id, $day->setTime(9, 0), ['Fever']);
    diseaseTrendAppointment(3004, $other->id, $day->setTime(10, 0), ['Fever']);

    // Explicitly picking their own branch works.
    $this->actingAs($nurse)->get(route('reports.disease-trend', [
        'start_date' => '2026-04-11',
        'end_date' => '2026-04-11',
        'clinic_id' => $own->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scopeLabel', 'DT-Own2 Clinic')->where('rows.0.total', 1));

    // Requesting the other branch is replaced with their own, not another branch.
    $this->actingAs($nurse)->get(route('reports.disease-trend', [
        'start_date' => '2026-04-11',
        'end_date' => '2026-04-11',
        'clinic_id' => $other->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scopeLabel', 'DT-Own2 Clinic')->where('rows.0.total', 1));
});

it('lets a global user pick any single branch', function () {
    $own = Clinic::firstOrCreate(['name' => 'DT-Global1 Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'DT-Global2 Clinic']);
    $global = staffUser(Role::DIRECTOR);

    $day = CarbonImmutable::parse('2026-04-12');
    diseaseTrendAppointment(3005, $own->id, $day->setTime(9, 0), ['Cold']);
    diseaseTrendAppointment(3006, $other->id, $day->setTime(10, 0), ['Cold']);

    $this->actingAs($global)->get(route('reports.disease-trend', [
        'start_date' => '2026-04-12',
        'end_date' => '2026-04-12',
        'clinic_id' => $other->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scopeLabel', 'DT-Global2 Clinic')->where('rows.0.total', 1));
});

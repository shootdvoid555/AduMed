<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function scopeStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function branchStaffUser(string $branch): User
{
    $clinic = Clinic::firstOrCreate(['name' => $branch.' Clinic']);
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TEST-'.$user->id,
        'role' => Role::NURSE,
        'clinic_branch' => $branch,
        'is_active' => true,
    ]);

    expect($clinic->id)->not->toBeNull();

    return $user;
}

it('locks a branch staff member to their own clinic even when another clinic_id is requested', function () {
    $own = Clinic::firstOrCreate(['name' => 'Alpha Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'Beta Clinic']);
    $staffUser = branchStaffUser('Alpha');

    $day = CarbonImmutable::parse('2026-06-10');
    scopeStudent(2001);
    scopeStudent(2002);
    StudentAppointment::create(['student_number' => 2001, 'status' => 'completed', 'scheduled_at' => $day->setTime(9, 0), 'clinic_id' => $own->id]);
    StudentAppointment::create(['student_number' => 2002, 'status' => 'completed', 'scheduled_at' => $day->setTime(10, 0), 'clinic_id' => $other->id]);

    $this->actingAs($staffUser)->get(route('reports.foot-traffic', [
        'start_date' => '2026-06-10',
        'end_date' => '2026-06-10',
        'clinic_id' => $other->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.total', 1));
});

it('lets a global user pick any clinic', function () {
    $own = Clinic::firstOrCreate(['name' => 'Gamma Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'Delta Clinic']);
    $globalUser = staffUser(Role::DIRECTOR);

    $day = CarbonImmutable::parse('2026-06-11');
    scopeStudent(2003);
    scopeStudent(2004);
    StudentAppointment::create(['student_number' => 2003, 'status' => 'completed', 'scheduled_at' => $day->setTime(9, 0), 'clinic_id' => $own->id]);
    StudentAppointment::create(['student_number' => 2004, 'status' => 'completed', 'scheduled_at' => $day->setTime(10, 0), 'clinic_id' => $other->id]);

    $this->actingAs($globalUser)->get(route('reports.foot-traffic', [
        'start_date' => '2026-06-11',
        'end_date' => '2026-06-11',
        'clinic_id' => $other->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.total', 1));
});

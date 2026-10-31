<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function puStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function puBranchStaff(string $branch): User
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

function puCompletedAppointment(int $studentNumber, int $clinicId, ?int $completedById, CarbonImmutable $when): StudentAppointment
{
    puStudent($studentNumber);

    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'scheduled_at' => $when,
        'clinic_id' => $clinicId,
        'status' => 'completed',
        'appointment_type' => 'General',
        'completed_by' => $completedById,
        'completed_at' => $when,
    ]);
}

it('only shows a branch nurse their own clinic on both the main and by-staff tables', function () {
    $own = Clinic::firstOrCreate(['name' => 'PU-Own Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'PU-Other Clinic']);
    $nurse = puBranchStaff('PU-Own');

    $nurseStaff = $nurse->clinicStaff;

    $day = CarbonImmutable::parse('2026-08-10');
    puCompletedAppointment(7001, $own->id, $nurseStaff->id, $day->setTime(9, 0));
    puCompletedAppointment(7002, $other->id, $nurseStaff->id, $day->setTime(10, 0));

    $this->actingAs($nurse)->get(route('reports.provider-utilization', [
        'start_date' => '2026-08-10', 'end_date' => '2026-08-10',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows) => collect($rows)->pluck('clinic')->unique()->all() === ['PU-Own Clinic'])
            ->where('byStaffRows', fn ($rows) => collect($rows)->pluck('clinic')->unique()->all() === ['PU-Own Clinic']));
});

it('lets a director see every branch combined, or filter to one', function () {
    $own = Clinic::firstOrCreate(['name' => 'PU-Director1 Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'PU-Director2 Clinic']);
    $director = staffUser(Role::DIRECTOR);
    $directorStaff = $director->clinicStaff;

    $day = CarbonImmutable::parse('2026-08-11');
    puCompletedAppointment(7003, $own->id, $directorStaff->id, $day->setTime(9, 0));
    puCompletedAppointment(7004, $other->id, $directorStaff->id, $day->setTime(10, 0));

    $this->actingAs($director)->get(route('reports.provider-utilization', [
        'start_date' => '2026-08-11', 'end_date' => '2026-08-11',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 2));

    $this->actingAs($director)->get(route('reports.provider-utilization', [
        'start_date' => '2026-08-11', 'end_date' => '2026-08-11', 'clinic_id' => $other->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows', fn ($rows) => collect($rows)->pluck('clinic')->unique()->all() === ['PU-Director2 Clinic']));
});

it('agrees on the completed total between the main table and the by-staff table', function () {
    $clinic = Clinic::firstOrCreate(['name' => 'PU-Totals Clinic']);
    $director = staffUser(Role::DIRECTOR);
    $directorStaff = $director->clinicStaff;

    $day = CarbonImmutable::parse('2026-08-12');
    puCompletedAppointment(7005, $clinic->id, $directorStaff->id, $day->setTime(9, 0));
    puCompletedAppointment(7006, $clinic->id, $directorStaff->id, $day->setTime(10, 0));

    $mainCompleted = null;
    $byStaffCompleted = null;

    $this->actingAs($director)->get(route('reports.provider-utilization', [
        'start_date' => '2026-08-12', 'end_date' => '2026-08-12', 'clinic_id' => $clinic->id,
    ]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$mainCompleted, &$byStaffCompleted) {
            $page->where('rows', function ($rows) use (&$mainCompleted) {
                $mainCompleted = collect($rows)->sum('completed');

                return true;
            })->where('byStaffRows', function ($rows) use (&$byStaffCompleted) {
                $byStaffCompleted = collect($rows)->sum('completed');

                return true;
            });
        });

    expect($mainCompleted)->toBe($byStaffCompleted)->toBe(2);
});

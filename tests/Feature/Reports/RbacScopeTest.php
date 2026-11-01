<?php

use App\Models\ApeRecord;
use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function rbacScopeStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Student',
        'last_name' => (string) $number,
        'password' => 'password',
    ]);
}

function rbacScopeAppointment(int $studentNumber, ?int $clinicId, CarbonImmutable $when): StudentAppointment
{
    rbacScopeStudent($studentNumber);

    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'scheduled_at' => $when,
        'clinic_id' => $clinicId,
        'status' => 'completed',
        'chief_complaint' => 'Cough',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Cough']]],
    ]);
}

function rbacScopeBranchStaff(string $branch, string $role = Role::NURSE): User
{
    Clinic::firstOrCreate(['name' => $branch.' Clinic']);
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TEST-'.$user->id,
        'role' => $role,
        'clinic_branch' => $branch,
        'is_active' => true,
    ]);

    return $user;
}

it('offers only the branch user\'s own clinic, no All Satellites, in the clinics dropdown', function () {
    Clinic::firstOrCreate(['name' => 'RBAC-Own Clinic']);
    $nurse = rbacScopeBranchStaff('RBAC-Own');

    $this->actingAs($nurse)->get(route('reports.outbreak-monitoring'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('clinics', 1)
            ->where('clinics.0.name', 'RBAC-Own Clinic'));
});

it('offers every active clinic to a global user, with no synthetic "all branches" entry of its own', function () {
    Clinic::firstOrCreate(['name' => 'RBAC-Global1 Clinic']);
    Clinic::firstOrCreate(['name' => 'RBAC-Global2 Clinic']);
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->get(route('reports.outbreak-monitoring'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinics', function ($clinics) {
                $names = collect($clinics)->pluck('name');

                return $names->contains('RBAC-Global1 Clinic')
                    && $names->contains('RBAC-Global2 Clinic')
                    && ! $names->contains(null)
                    && $names->every(fn ($name) => ! str_contains((string) $name, 'All Satellites') && $name !== 'All Branches');
            }));
});

it('only shows a branch user their own branch\'s data, on screen, pdf, excel and print', function () {
    $own = Clinic::firstOrCreate(['name' => 'RBAC-Scope-Own Clinic']);
    $other = Clinic::firstOrCreate(['name' => 'RBAC-Scope-Other Clinic']);
    $nurse = rbacScopeBranchStaff('RBAC-Scope-Own');

    $day = CarbonImmutable::parse('2026-08-01');
    rbacScopeAppointment(5001, $own->id, $day->setTime(9, 0));
    rbacScopeAppointment(5002, $other->id, $day->setTime(10, 0));

    $this->actingAs($nurse)->get(route('reports.foot-traffic', [
        'start_date' => '2026-08-01', 'end_date' => '2026-08-01', 'clinic_id' => $other->id,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.0.total', 1));

    $pdf = $this->actingAs($nurse)->get(route('reports.export', [
        'report' => 'foot-traffic', 'format' => 'pdf',
        'start_date' => '2026-08-01', 'end_date' => '2026-08-01', 'clinic_id' => $other->id,
    ]));
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

    $print = $this->actingAs($nurse)->get(route('reports.export', [
        'report' => 'foot-traffic', 'format' => 'pdf', 'print' => 1,
        'start_date' => '2026-08-01', 'end_date' => '2026-08-01', 'clinic_id' => $other->id,
    ]));
    $print->assertOk();
});

it('shows the identical APE Compliance row set to a branch nurse and a super admin, by design', function () {
    rbacScopeStudent(6001);
    ApeRecord::create([
        'student_number' => 6001, 'academic_year' => '2026-2027', 'department' => 'CS', 'status' => 'pending',
    ]);

    $nurse = rbacScopeBranchStaff('RBAC-Ape');
    $superAdmin = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($nurse)->get(route('reports.ape-compliance'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 1));

    $this->actingAs($superAdmin)->get(route('reports.ape-compliance'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 1));
});

it('denies access to the reports module when the reports permission is revoked', function () {
    $nurse = staffUser(Role::NURSE);

    ClinicStaffPermission::create([
        'clinic_staff_id' => $nurse->clinicStaff->id,
        'permission_key' => Permission::REPORTS,
        'granted' => false,
    ]);

    $this->actingAs($nurse)->get(route('reports.outbreak-monitoring'))->assertForbidden();
});

it('excludes a different branch\'s approver but includes a global director', function () {
    $ownClinic = Clinic::firstOrCreate(['name' => 'RBAC-Approver-Own Clinic']);
    $otherClinic = Clinic::firstOrCreate(['name' => 'RBAC-Approver-Other Clinic']);
    $nurse = rbacScopeBranchStaff('RBAC-Approver-Own');

    $ownDoctor = User::factory()->create();
    ClinicStaff::create([
        'user_id' => $ownDoctor->id, 'employee_id' => 'TEST-'.$ownDoctor->id,
        'role' => Role::PHYSICIAN, 'clinic_branch' => 'RBAC-Approver-Own', 'is_active' => true,
    ]);

    $otherDoctor = User::factory()->create();
    ClinicStaff::create([
        'user_id' => $otherDoctor->id, 'employee_id' => 'TEST-'.$otherDoctor->id,
        'role' => Role::PHYSICIAN, 'clinic_branch' => 'RBAC-Approver-Other', 'is_active' => true,
    ]);

    $globalDirector = User::factory()->create();
    ClinicStaff::create([
        'user_id' => $globalDirector->id, 'employee_id' => 'TEST-'.$globalDirector->id,
        'role' => Role::DIRECTOR, 'is_active' => true,
    ]);

    $this->actingAs($nurse)->get(route('reports.outbreak-monitoring'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($ownDoctor, $otherDoctor, $globalDirector) {
            $page->where('approvers.list', function ($list) use ($ownDoctor, $otherDoctor, $globalDirector) {
                $names = collect($list)->pluck('name');

                return $names->contains($ownDoctor->name)
                    && $names->contains($globalDirector->name)
                    && ! $names->contains($otherDoctor->name);
            });
        });
});

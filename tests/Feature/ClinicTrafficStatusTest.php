<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\ClinicTrafficStatus;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function trafficStatusStaff(?string $branch, string $role = Role::NURSE): User
{
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TS-'.$user->id,
        'role' => $role,
        'is_active' => true,
        'clinic_branch' => $branch,
    ]);

    return $user;
}

function grantTrafficStatusOverride(User $user, string $permission, bool $granted): void
{
    ClinicStaffPermission::create([
        'clinic_staff_id' => $user->clinicStaff->id,
        'permission_key' => $permission,
        'granted' => $granted,
    ]);
}

function trafficStatusStudent(int $number = 202600960): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Traffic',
        'last_name' => 'Status',
        'email' => "trafficstatus{$number}@example.com",
        'phone' => '09171234600',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

beforeEach(function () {
    Clinic::query()->update(['is_active' => true]);
});

// ─── Status persistence ────────────────────────────────────────────────────

it('saves each of the four permitted statuses', function (string $status) {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic'); // Nurse: view + manage by default.

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => $status])
        ->assertOk()
        ->assertJson(['status' => $status]);

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe($status);
})->with(['low', 'moderate', 'slightly_crowded', 'overcrowded']);

it('rejects a status value outside the allowed set', function () {
    $staff = trafficStatusStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'extremely_crowded'])
        ->assertSessionHasErrors('status');
});

it('persists the status across separate requests', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'overcrowded'])
        ->assertOk();

    $this->actingAs($staff)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trafficStatus.clinicId', $stClinic->id)
            ->where('trafficStatus.status', 'overcrowded'));
});

it('enforces exactly one status row per clinic via the unique constraint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();

    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'low']);

    expect(fn () => ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'moderate']))
        ->toThrow(QueryException::class);
});

it('updates the timestamp and updater attribution on every change', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'moderate'])
        ->assertOk();

    $first = ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first();
    expect($first->updated_by_user_id)->toBe($staff->id)
        ->and($first->updated_at)->not->toBeNull();

    $otherStaff = trafficStatusStaff('ST Clinic');

    $this->actingAs($otherStaff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'overcrowded'])
        ->assertOk();

    $second = ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first();
    expect($second->updated_by_user_id)->toBe($otherStaff->id)
        ->and($second->status)->toBe('overcrowded');
});

it('does not duplicate or lose a row across repeated first-time initialization attempts', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();

    $this->actingAs($staff)->patch(route('clinic.traffic-status.update'), ['status' => 'low'])->assertOk();
    $this->actingAs($staff)->patch(route('clinic.traffic-status.update'), ['status' => 'moderate'])->assertOk();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->count())->toBe(1)
        ->and(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe('moderate');
});

// ─── Permissions ────────────────────────────────────────────────────────────

it('hides the card and rejects updates for staff with neither permission', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic', Role::PHYSICIAN); // Physician: neither key by default.

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('lets view-only staff see the status but not change it', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'slightly_crowded']);

    // Physician normally has neither key; grant only the base view permission.
    $staff = trafficStatusStaff('ST Clinic', Role::PHYSICIAN);
    grantTrafficStatusOverride($staff, Permission::CLINIC_TRAFFIC_STATUS, true);

    // Physicians can't reach Master Schedule at all (no clinic_master_schedule
    // permission), so grant it too, purely to exercise the traffic-status
    // view/manage distinction in isolation.
    grantTrafficStatusOverride($staff, Permission::CLINIC_MASTER_SCHEDULE, true);

    $this->actingAs($staff)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trafficStatus.status', 'slightly_crowded')
            ->where('trafficStatus.canManage', false));

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'overcrowded'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe('slightly_crowded');
});

it('grants effective view access from the manage permission alone, without the base key', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic', Role::PHYSICIAN);
    grantTrafficStatusOverride($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE, true);
    grantTrafficStatusOverride($staff, Permission::CLINIC_MASTER_SCHEDULE, true);

    $this->actingAs($staff)
        ->get(route('clinic.master.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trafficStatus.canManage', true));

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'moderate'])
        ->assertOk();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe('moderate');
});

it('lets a manage-permission staff member update only their own branch', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $svClinic = Clinic::where('name', 'SV Clinic')->first();
    $stStaff = trafficStatusStaff('ST Clinic');
    $svStaff = trafficStatusStaff('SV Clinic');

    $this->actingAs($stStaff)->patch(route('clinic.traffic-status.update'), ['status' => 'low'])->assertOk();
    $this->actingAs($svStaff)->patch(route('clinic.traffic-status.update'), ['status' => 'overcrowded'])->assertOk();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe('low')
        ->and(ClinicTrafficStatus::where('clinic_id', $svClinic->id)->first()->status)->toBe('overcrowded');
});

it('lets global staff view the selected branch but never modify any branch', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'moderate']);

    // Global staff: clinic_branch null. Director default-grants both the
    // branch filter and the traffic-status keys, but manage must still be a
    // no-op for them because they have no concrete branch of their own.
    $globalStaff = trafficStatusStaff(null, Role::DIRECTOR);

    $this->actingAs($globalStaff)
        ->get(route('clinic.master.schedule', ['branch' => 'ST Clinic']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trafficStatus.status', 'moderate')
            ->where('trafficStatus.canManage', false));

    $this->actingAs($globalStaff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'overcrowded'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->first()->status)->toBe('moderate');
});

it('forbids an inactive staff member from updating a status', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');
    $staff->clinicStaff->update(['is_active' => false]);

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('forbids updating the status of an inactive clinic', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $stClinic->update(['is_active' => false]);
    $staff = trafficStatusStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('requires the clinic_traffic_status_manage permission even if the caller is otherwise a valid staff member', function () {
    $staff = trafficStatusStaff('ST Clinic', Role::DENTIST); // neither key by default

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();
});

it('lets a per-staff override revoke the manage permission a role grants by default', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic'); // Nurse defaults to manage.
    grantTrafficStatusOverride($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE, false);

    $this->actingAs($staff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

// ─── Patient interface ──────────────────────────────────────────────────────

it('shows patients a status label and tone, never a numeric count', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'overcrowded']);
    $student = trafficStatusStudent();

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(function (Assert $page) use ($stClinic) {
            $page->where('clinicTraffic', function ($branches) use ($stClinic) {
                $branch = collect($branches)->firstWhere('id', $stClinic->id);

                return $branch !== null
                    && $branch['status'] === 'overcrowded'
                    && $branch['label'] === 'Overcrowded'
                    && ! array_key_exists('count', $branch)
                    && ! array_key_exists('level', $branch);
            });
        });
});

it('does not expose a way for patients to write to the traffic status endpoint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $student = trafficStatusStudent();

    // A real patient session never authenticates on the staff ("web") guard,
    // so in production this is stopped by the route's auth middleware before
    // it reaches the controller. A student has no clinic_staff record either
    // way, so the controller's own check blocks it too (see the equivalent
    // note on the pre-revision counter feature's test for the full guard
    // quirk this depends on).
    $this->actingAs($student, 'student')
        ->patch(route('clinic.traffic-status.update'), ['status' => 'low'])
        ->assertForbidden();

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('excludes inactive clinics from the patient-facing traffic list', function () {
    Clinic::where('name', 'ST Clinic')->update(['is_active' => false]);
    $student = trafficStatusStudent(202600961);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinicTraffic', fn ($branches) => collect($branches)->firstWhere('name', 'ST Clinic') === null));
});

it('reports a low status for a branch with no status row yet, without creating one', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $student = trafficStatusStudent(202600962);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(function (Assert $page) use ($stClinic) {
            $page->where('clinicTraffic', function ($branches) use ($stClinic) {
                $branch = collect($branches)->firstWhere('id', $stClinic->id);

                return $branch !== null
                    && $branch['status'] === 'low'
                    && $branch['label'] === 'Low Traffic'
                    && $branch['updatedAt'] === null;
            });
        });

    expect(ClinicTrafficStatus::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('reflects a real last-updated timestamp once staff have reported a status', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');
    $this->actingAs($staff)->patch(route('clinic.traffic-status.update'), ['status' => 'moderate'])->assertOk();

    $student = trafficStatusStudent(202600963);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(function (Assert $page) use ($stClinic) {
            $page->where('clinicTraffic', function ($branches) use ($stClinic) {
                $branch = collect($branches)->firstWhere('id', $stClinic->id);

                return $branch !== null
                    && $branch['status'] === 'moderate'
                    && $branch['updatedAt'] !== null;
            });
        });
});

it('still renders the Overview dashboard without any traffic-status data', function () {
    $staff = trafficStatusStaff(null, Role::DIRECTOR);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicStaff/Dashboard')
            ->has('tiles')
            ->missing('footTraffic')
            ->missing('trafficStatus'));
});

it('still renders the patient home page with its existing data intact', function () {
    $student = trafficStatusStudent(202600964);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Patient/Home')
            ->where('patientType', 'student')
            ->has('upcomingAppointments')
            ->has('careNotes')
            ->has('clinicTraffic'));
});

// ─── Polling endpoints ──────────────────────────────────────────────────────

it('returns the current branch status from the staff polling endpoint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = trafficStatusStaff('ST Clinic');
    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'overcrowded']);

    $this->actingAs($staff)
        ->getJson(route('clinic.traffic-status.show'))
        ->assertOk()
        ->assertJson([
            'trafficStatus' => [
                'clinicId' => $stClinic->id,
                'status' => 'overcrowded',
                'canManage' => true,
            ],
        ]);
});

it('reflects another staff member\'s change through the staff polling endpoint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $firstStaff = trafficStatusStaff('ST Clinic');
    $secondStaff = trafficStatusStaff('ST Clinic');

    $this->actingAs($firstStaff)
        ->patch(route('clinic.traffic-status.update'), ['status' => 'slightly_crowded'])
        ->assertOk();

    // A different staff member's own poll request — simulating a second open
    // tab — must see the first staff member's change without any reload.
    $this->actingAs($secondStaff)
        ->getJson(route('clinic.traffic-status.show'))
        ->assertOk()
        ->assertJson(['trafficStatus' => ['status' => 'slightly_crowded']]);
});

it('blocks the staff polling endpoint for staff with neither traffic-status permission', function () {
    $staff = trafficStatusStaff('ST Clinic', Role::PHYSICIAN);

    $this->actingAs($staff)
        ->getJson(route('clinic.traffic-status.show'))
        ->assertForbidden();
});

it('blocks an unauthenticated request to the staff polling endpoint', function () {
    $this->getJson(route('clinic.traffic-status.show'))->assertUnauthorized();
});

it('returns the same patient-facing shape from the polling endpoint as the home page prop', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicTrafficStatus::create(['clinic_id' => $stClinic->id, 'status' => 'moderate']);
    $student = trafficStatusStudent(202600965);

    $response = $this->actingAs($student, 'student')
        ->getJson(route('student.clinic-traffic'))
        ->assertOk();

    $branch = collect($response->json('branches'))->firstWhere('id', $stClinic->id);

    expect($branch)->not->toBeNull()
        ->and($branch['status'])->toBe('moderate')
        ->and($branch['label'])->toBe('Moderate Traffic');
});

it('excludes inactive clinics from the patient polling endpoint', function () {
    Clinic::where('name', 'ST Clinic')->update(['is_active' => false]);
    $student = trafficStatusStudent(202600966);

    $response = $this->actingAs($student, 'student')
        ->getJson(route('student.clinic-traffic'))
        ->assertOk();

    expect(collect($response->json('branches'))->firstWhere('name', 'ST Clinic'))->toBeNull();
});

it('blocks an unauthenticated request to the patient polling endpoint', function () {
    $this->getJson(route('student.clinic-traffic'))->assertUnauthorized();
});

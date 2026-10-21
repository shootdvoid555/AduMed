<?php

use App\Models\Clinic;
use App\Models\ClinicFootTrafficCounter;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function footTrafficStaff(?string $branch): User
{
    $user = User::factory()->create();

    ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'FT-'.$user->id,
        'role' => Role::NURSE,
        'is_active' => true,
        'clinic_branch' => $branch,
    ]);

    return $user;
}

function footTrafficStudent(int $number = 202600950): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Traffic',
        'last_name' => 'Student',
        'email' => "traffic{$number}@example.com",
        'phone' => '09171234599',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

beforeEach(function () {
    Clinic::query()->update(['is_active' => true]);
});

it('creates a counter the first time a branch is incremented, defaulting to zero', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->exists())->toBeFalse();

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertOk()
        ->assertJson(['current_count' => 1]);

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->count())->toBe(1)
        ->and(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->first()->current_count)->toBe(1);
});

it('enforces exactly one counter row per clinic via the unique constraint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();

    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 2]);

    expect(fn () => ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 5]))
        ->toThrow(QueryException::class);
});

it('increments the count for the staff member\'s own branch', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertOk();

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertOk()
        ->assertJson(['current_count' => 2, 'level' => 'low']);
});

it('decrements the count for the staff member\'s own branch', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');
    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 3]);

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'decrement'])
        ->assertOk()
        ->assertJson(['current_count' => 2]);
});

it('never lets the count go below zero, even across repeated decrements', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');
    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 1]);

    // First decrement succeeds (1 -> 0); the second must be a safe no-op
    // rather than going negative, exercising the same WHERE current_count
    // >= 1 guard that protects against a true concurrent race.
    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'decrement'])
        ->assertOk()
        ->assertJson(['current_count' => 0]);

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'decrement'])
        ->assertOk()
        ->assertJson(['current_count' => 0]);

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->first()->current_count)->toBe(0);
});

it('rejects a decrement attempt when the counter row does not exist yet', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'decrement'])
        ->assertOk()
        ->assertJson(['current_count' => 0]);

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->first()->current_count)->toBe(0);
});

it('persists the count across separate requests', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertOk();

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('footTraffic.0.clinicId', $stClinic->id)
            ->where('footTraffic.0.count', 1));
});

it('keeps counts for different branches fully isolated', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $svClinic = Clinic::where('name', 'SV Clinic')->first();
    $stStaff = footTrafficStaff('ST Clinic');
    $svStaff = footTrafficStaff('SV Clinic');

    $this->actingAs($stStaff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertOk();

    $this->actingAs($svStaff)
        ->patch(route('dashboard.foot-traffic.update', $svClinic), ['direction' => 'increment'])
        ->assertOk();
    $this->actingAs($svStaff)
        ->patch(route('dashboard.foot-traffic.update', $svClinic), ['direction' => 'increment'])
        ->assertOk();

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->first()->current_count)->toBe(1)
        ->and(ClinicFootTrafficCounter::where('clinic_id', $svClinic->id)->first()->current_count)->toBe(2);
});

it('forbids a branch-scoped staff member from updating a different branch\'s count', function () {
    $svClinic = Clinic::where('name', 'SV Clinic')->first();
    $stStaff = footTrafficStaff('ST Clinic');

    $this->actingAs($stStaff)
        ->patch(route('dashboard.foot-traffic.update', $svClinic), ['direction' => 'increment'])
        ->assertForbidden();

    expect(ClinicFootTrafficCounter::where('clinic_id', $svClinic->id)->exists())->toBeFalse();
});

it('forbids an otherwise authorized staff member from updating an inactive clinic\'s counter', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $stClinic->update(['is_active' => false]);
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertForbidden();

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('forbids decrementing an inactive clinic\'s counter even when one already exists', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 3]);
    $stClinic->update(['is_active' => false]);
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'decrement'])
        ->assertForbidden();

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->first()->current_count)->toBe(3);
});

it('excludes an inactive clinic from the staff dashboard\'s foot traffic list even for its own assigned staff', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $stClinic->update(['is_active' => false]);
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->has('footTraffic', 0));
});

it('forbids a global staff member from editing any branch\'s count', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $globalStaff = footTrafficStaff(null);

    $this->actingAs($globalStaff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertForbidden();

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('forbids an inactive staff member from updating a count', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');
    $staff->clinicStaff->update(['is_active' => false]);

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertForbidden();
});

it('rejects an invalid direction value', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'sideways'])
        ->assertSessionHasErrors('direction');
});

it('requires the overview permission to update a count', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');
    $staff->clinicStaff->update(['role' => Role::PHYSICIAN]);
    // Physician role does not include Permission::OVERVIEW by default.

    $this->actingAs($staff)
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertForbidden();
});

it('shows a global staff member every active branch read-only on the dashboard', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 3]);
    $globalStaff = footTrafficStaff(null);

    $this->actingAs($globalStaff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('footTraffic', fn (Assert $branches) => $branches->each(fn (Assert $branch) => $branch
                ->where('canEdit', false)
                ->etc())));
});

it('gives a branch-scoped staff member edit rights only on their own branch', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $staff = footTrafficStaff('ST Clinic');

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('footTraffic', 1)
            ->where('footTraffic.0.clinicId', $stClinic->id)
            ->where('footTraffic.0.canEdit', true));
});

it('gives a patient read-only access to every active branch\'s traffic data', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    ClinicFootTrafficCounter::create(['clinic_id' => $stClinic->id, 'current_count' => 4]);
    $student = footTrafficStudent();

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinicTraffic', function ($branches) use ($stClinic) {
                $branch = collect($branches)->firstWhere('id', $stClinic->id);

                return $branch !== null
                    && $branch['count'] === 4
                    && $branch['level'] === 'low'
                    && array_key_exists('updatedAt', $branch);
            }));
});

it('does not expose a way for patients to write to the foot traffic endpoint', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $student = footTrafficStudent();

    // A real patient session never authenticates on the staff ("web") guard,
    // so in production this is stopped by the route's `auth` middleware
    // before it reaches the controller. A student has no clinic_staff
    // record either way, so the controller's own check blocks it too.
    $this->actingAs($student, 'student')
        ->patch(route('dashboard.foot-traffic.update', $stClinic), ['direction' => 'increment'])
        ->assertForbidden();

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('excludes inactive clinics from the patient-facing traffic list', function () {
    Clinic::where('name', 'ST Clinic')->update(['is_active' => false]);
    $student = footTrafficStudent(202600951);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinicTraffic', fn ($branches) => collect($branches)->firstWhere('name', 'ST Clinic') === null));
});

it('reports a count of zero for a branch with no counter row yet, without creating one', function () {
    $stClinic = Clinic::where('name', 'ST Clinic')->first();
    $student = footTrafficStudent(202600952);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinicTraffic.0.count', 0)
            ->where('clinicTraffic.0.level', 'low'));

    expect(ClinicFootTrafficCounter::where('clinic_id', $stClinic->id)->exists())->toBeFalse();
});

it('classifies traffic levels at the provisional 5/6 and 15/16 boundaries', function () {
    expect(ClinicFootTrafficCounter::levelFor(0))->toBe('low')
        ->and(ClinicFootTrafficCounter::levelFor(5))->toBe('low')
        ->and(ClinicFootTrafficCounter::levelFor(6))->toBe('moderate')
        ->and(ClinicFootTrafficCounter::levelFor(15))->toBe('moderate')
        ->and(ClinicFootTrafficCounter::levelFor(16))->toBe('high')
        ->and(ClinicFootTrafficCounter::levelFor(100))->toBe('high');
});

it('still renders the Overview dashboard with its existing analytics data intact', function () {
    $staff = footTrafficStaff(null);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicStaff/Dashboard')
            ->has('tiles')
            ->has('epidemicCurve')
            ->has('footTraffic'));
});

it('still renders the patient home page with its existing data intact', function () {
    $student = footTrafficStudent(202600953);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Patient/Home')
            ->where('patientType', 'student')
            ->has('upcomingAppointments')
            ->has('careNotes')
            ->has('clinicTraffic'));
});

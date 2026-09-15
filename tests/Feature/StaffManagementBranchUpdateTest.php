<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Support\Rbac\Role;

function targetStaff(?string $branch = null): ClinicStaff
{
    $user = \App\Models\User::factory()->create();

    return ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TARGET-'.$user->id,
        'position' => 'Nurse',
        'role' => Role::NURSE,
        'is_active' => true,
        'clinic_branch' => $branch,
    ]);
}

it('lets an authorized staff management user change a staff member\'s clinic branch', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    $target = targetStaff();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => 'ST Clinic'])
        ->assertRedirect(route('staff.management.index'));

    expect($target->fresh()->clinic_branch)->toBe('ST Clinic');
});

it('lets an authorized staff management user clear a staff member\'s clinic branch back to global', function () {
    $target = targetStaff('ST Clinic');

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => null])
        ->assertRedirect(route('staff.management.index'));

    expect($target->fresh()->clinic_branch)->toBeNull();
});

it('does not let an unauthorized user update a staff member\'s clinic branch', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    $target = targetStaff();

    // Nurse role has no `staff_management` permission (see Role::DEFAULT_PERMISSIONS).
    $this->actingAs(staffUser(Role::NURSE))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => 'ST Clinic'])
        ->assertForbidden();

    expect($target->fresh()->clinic_branch)->toBeNull();
});

it('rejects a clinic branch value that does not match an active clinic', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    $target = targetStaff();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => 'Not A Real Branch'])
        ->assertSessionHasErrors('clinic_branch');

    expect($target->fresh()->clinic_branch)->toBeNull();
});

it('rejects a clinic branch matching an inactive clinic', function () {
    Clinic::firstOrCreate(['name' => 'Closed Clinic'], ['is_active' => false, 'accepts_appointments' => false]);
    $target = targetStaff();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => 'Closed Clinic'])
        ->assertSessionHasErrors('clinic_branch');

    expect($target->fresh()->clinic_branch)->toBeNull();
});

it('changing the clinic branch does not touch unrelated staff fields', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    $target = targetStaff();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['clinic_branch' => 'ST Clinic'])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $target->fresh();
    expect($fresh->position)->toBe('Nurse')
        ->and($fresh->role)->toBe(Role::NURSE)
        ->and($fresh->is_active)->toBeTrue();
});

it('changing an unrelated field like role does not touch the clinic branch', function () {
    $target = targetStaff('ST Clinic');

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['role' => Role::PHYSICIAN])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $target->fresh();
    expect($fresh->role)->toBe(Role::PHYSICIAN)
        ->and($fresh->clinic_branch)->toBe('ST Clinic');
});

it('still lets an authorized user toggle active status without other fields present', function () {
    $target = targetStaff('ST Clinic');

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['is_active' => false])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $target->fresh();
    expect($fresh->is_active)->toBeFalse()
        ->and($fresh->clinic_branch)->toBe('ST Clinic')
        ->and($fresh->position)->toBe('Nurse');
});

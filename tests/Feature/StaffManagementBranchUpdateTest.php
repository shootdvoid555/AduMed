<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;

function targetStaff(?string $branch = null): ClinicStaff
{
    $user = \App\Models\User::factory()->create();

    return ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TARGET-'.$user->id,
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
    expect($fresh->role)->toBe(Role::NURSE)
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
        ->and($fresh->role)->toBe(Role::NURSE);
});

it('updates role and permission overrides together from the Manage modal', function () {
    $target = targetStaff();

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'role' => Role::PHYSICIAN,
            'overrides' => [Permission::INVENTORY => 'grant', Permission::OVERVIEW => 'revoke'],
        ])
        ->assertRedirect(route('staff.management.index'))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->role)->toBe(Role::PHYSICIAN)
        ->and($target->permissionOverrides()->where('permission_key', Permission::INVENTORY)->value('granted'))->toBeTrue()
        ->and($target->permissionOverrides()->where('permission_key', Permission::OVERVIEW)->value('granted'))->toBeFalse();
});

it('still saves overrides without a role', function () {
    $target = targetStaff();

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::INVENTORY => 'grant'],
        ])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->role)->toBe(Role::NURSE);
});

it('rejects an invalid role and persists nothing', function () {
    $target = targetStaff();

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'role' => 'janitor',
            'overrides' => [Permission::INVENTORY => 'grant'],
        ])
        ->assertSessionHasErrors('role');

    expect($target->fresh()->role)->toBe(Role::NURSE)
        ->and($target->permissionOverrides()->count())->toBe(0);
});

it('forbids the Manage modal endpoints without the staff_management permission', function () {
    $target = targetStaff();

    $this->actingAs(staffUser(Role::NURSE))
        ->patch(route('staff.management.permissions.update', $target), [
            'role' => Role::DIRECTOR,
            'overrides' => [],
        ])
        ->assertForbidden();

    expect($target->fresh()->role)->toBe(Role::NURSE);
});

it('exposes role and overrides on the staff index without a position field', function () {
    $target = targetStaff();
    $target->permissionOverrides()->create(['permission_key' => Permission::INVENTORY, 'granted' => true]);

    $this->actingAs(staffUser())
        ->get(route('staff.management.index'))
        ->assertInertia(fn ($page) => $page->where('staff', function ($staff) use ($target) {
            $row = $staff->firstWhere('id', $target->id);

            return $row['role'] === Role::NURSE
                && ! array_key_exists('position', $row)
                && $row['overrides'][Permission::INVENTORY] === true;
        }));
});

it('saves the assigned branch together with role and overrides from the Manage modal', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    $target = targetStaff();

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'role' => Role::PHYSICIAN,
            'clinic_branch' => 'ST Clinic',
            'overrides' => [Permission::INVENTORY => 'grant'],
        ])
        ->assertRedirect(route('staff.management.index'))
        ->assertSessionHasNoErrors();

    expect($target->fresh()->clinic_branch)->toBe('ST Clinic')
        ->and($target->fresh()->role)->toBe(Role::PHYSICIAN);
});

it('clears the assigned branch to global from the Manage modal', function () {
    $target = targetStaff('ST Clinic');

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'clinic_branch' => null,
            'overrides' => [Permission::INVENTORY => 'default'],
        ])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->clinic_branch)->toBeNull();
});

it('leaves the assigned branch untouched when the Manage modal request omits it', function () {
    $target = targetStaff('ST Clinic');

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::INVENTORY => 'default'],
        ])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->clinic_branch)->toBe('ST Clinic');
});

it('rejects an invalid branch from the Manage modal and persists nothing', function () {
    $target = targetStaff();

    $this->actingAs(staffUser())
        ->patch(route('staff.management.permissions.update', $target), [
            'role' => Role::DIRECTOR,
            'clinic_branch' => 'Not A Real Branch',
            'overrides' => [Permission::INVENTORY => 'grant'],
        ])
        ->assertSessionHasErrors('clinic_branch');

    expect($target->fresh()->role)->toBe(Role::NURSE)
        ->and($target->fresh()->clinic_branch)->toBeNull()
        ->and($target->permissionOverrides()->count())->toBe(0);
});

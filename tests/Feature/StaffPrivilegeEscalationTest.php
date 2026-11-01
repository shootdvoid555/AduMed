<?php

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicStaffPermission;
use App\Models\User;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;

function staffOf(User $user): ClinicStaff
{
    return $user->clinicStaff;
}

/** Every key in the shape the Manage modal sends, all at their default. */
function untouchedOverrides(): array
{
    return array_fill_keys(Permission::ALL, 'default');
}

it('does not let a director promote themselves to super admin', function (string $route) {
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)
        ->patch(route($route, staffOf($director)), ['role' => Role::SUPER_ADMIN, 'overrides' => untouchedOverrides()])
        ->assertForbidden();

    expect(staffOf($director)->fresh()->role)->toBe(Role::DIRECTOR);
})->with(['staff.management.update', 'staff.management.permissions.update']);

it('does not let a director create a super admin or another director', function (string $role) {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('staff.management.store'), [
            'name' => 'New Admin',
            'email' => 'new-admin@example.test',
            'employee_id' => 'NEW-1',
            'role' => $role,
            // Global creators must choose a branch; null is All Branches.
            'clinic_branch' => null,
        ])
        ->assertForbidden();

    expect(ClinicStaff::where('employee_id', 'NEW-1')->exists())->toBeFalse();
})->with([Role::SUPER_ADMIN, Role::DIRECTOR]);

it('still lets a director create an ordinary staff member', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('staff.management.store'), [
            'name' => 'New Nurse',
            'email' => 'new-nurse@example.test',
            'employee_id' => 'NEW-2',
            'role' => Role::NURSE,
            // Global creators must choose a branch; null is All Branches.
            'clinic_branch' => null,
        ])
        ->assertRedirect(route('staff.management.index'));

    expect(ClinicStaff::where('employee_id', 'NEW-2')->value('role'))->toBe(Role::NURSE);
});

it('does not let a director grant or revoke a sensitive permission', function (string $permission, string $state) {
    $target = staffOf(staffUser(Role::NURSE));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [...untouchedOverrides(), $permission => $state],
        ])
        ->assertForbidden();

    expect($target->permissionOverrides()->count())->toBe(0);
})->with([
    'grant staff_management' => [Permission::STAFF_MANAGEMENT, 'grant'],
    'revoke staff_management' => [Permission::STAFF_MANAGEMENT, 'revoke'],
]);

it('does not let a director grant staff management indirectly by promoting someone to director', function () {
    $target = staffOf(staffUser(Role::NURSE));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['role' => Role::DIRECTOR])
        ->assertForbidden();

    expect($target->fresh()->role)->toBe(Role::NURSE);
});

it('does not let a nurse granted staff management escalate further', function () {
    $nurse = staffUser(Role::NURSE);
    ClinicStaffPermission::create([
        'clinic_staff_id' => staffOf($nurse)->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => true,
    ]);
    $target = staffOf(staffUser(Role::NURSE));

    $this->actingAs($nurse)
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [...untouchedOverrides(), Permission::STAFF_MANAGEMENT => 'grant'],
        ])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->patch(route('staff.management.update', $target), ['role' => Role::SUPER_ADMIN])
        ->assertForbidden();
});

it('does not let staff change their own active status', function (string $role) {
    $actor = staffUser($role);

    $this->actingAs($actor)
        ->patch(route('staff.management.update', staffOf($actor)), ['is_active' => false])
        ->assertForbidden();

    expect(staffOf($actor)->fresh()->is_active)->toBeTrue();
})->with([Role::DIRECTOR, Role::SUPER_ADMIN]);

it('does not let staff change their own permission overrides', function (string $role) {
    $actor = staffUser($role);

    $this->actingAs($actor)
        ->patch(route('staff.management.permissions.update', staffOf($actor)), [
            'overrides' => [...untouchedOverrides(), Permission::INVENTORY => 'revoke'],
        ])
        ->assertForbidden();

    expect(staffOf($actor)->permissionOverrides()->count())->toBe(0);
})->with([Role::DIRECTOR, Role::SUPER_ADMIN]);

it('still lets staff re-save their own Manage modal unchanged', function () {
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)
        ->patch(route('staff.management.permissions.update', staffOf($director)), [
            'role' => Role::DIRECTOR,
            'clinic_branch' => null,
            'overrides' => untouchedOverrides(),
        ])
        ->assertRedirect(route('staff.management.index'));
});

it('does not let staff change their own branch, to global or to another branch', function (?string $from, ?string $to, string $route) {
    Clinic::query()->whereIn('name', ['ST Clinic', 'SV Clinic'])->update(['is_active' => true]);
    $director = staffUser(Role::DIRECTOR);
    staffOf($director)->update(['clinic_branch' => $from]);

    $this->actingAs($director)
        ->patch(route($route, staffOf($director)), ['clinic_branch' => $to, 'overrides' => untouchedOverrides()])
        ->assertForbidden();

    expect(staffOf($director)->fresh()->clinic_branch)->toBe($from);
})->with([
    'branch to global' => ['ST Clinic', null, 'staff.management.update'],
    'branch to another branch' => ['ST Clinic', 'SV Clinic', 'staff.management.update'],
    'global to a branch' => [null, 'ST Clinic', 'staff.management.update'],
    'branch to global via modal' => ['ST Clinic', null, 'staff.management.permissions.update'],
]);

it('does not let a non super admin change a super admin\'s branch alone', function () {
    Clinic::query()->where('name', 'ST Clinic')->update(['is_active' => true]);
    staffUser(Role::SUPER_ADMIN);
    $superAdmin = staffOf(staffUser(Role::SUPER_ADMIN));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $superAdmin), ['clinic_branch' => 'ST Clinic'])
        ->assertForbidden();

    expect($superAdmin->fresh()->clinic_branch)->toBeNull();
});

it('does not let a director reactivate an account whose access would include sensitive permissions', function (string $role) {
    $target = staffOf(staffUser($role));
    if ($role === Role::NURSE) {
        ClinicStaffPermission::create([
            'clinic_staff_id' => $target->id,
            'permission_key' => Permission::STAFF_MANAGEMENT,
            'granted' => true,
        ]);
    }
    $target->forceFill(['is_active' => false])->save();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['is_active' => true])
        ->assertForbidden();

    expect($target->fresh()->is_active)->toBeFalse();
})->with([
    'a director' => [Role::DIRECTOR],
    'a nurse granted staff_management' => [Role::NURSE],
]);

it('does not let a nurse granted staff management reactivate an account to restore sensitive access', function () {
    $nurse = staffUser(Role::NURSE);
    ClinicStaffPermission::create([
        'clinic_staff_id' => staffOf($nurse)->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => true,
    ]);
    $target = staffOf(staffUser(Role::NURSE));
    ClinicStaffPermission::create([
        'clinic_staff_id' => $target->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => true,
    ]);
    $target->forceFill(['is_active' => false])->save();

    $this->actingAs($nurse)
        ->patch(route('staff.management.update', $target), ['is_active' => true])
        ->assertForbidden();

    expect($target->fresh()->is_active)->toBeFalse();
});

it('still lets a director reactivate an ordinary staff member', function () {
    $target = staffOf(staffUser(Role::NURSE));
    $target->forceFill(['is_active' => false])->save();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['is_active' => true])
        ->assertRedirect(route('staff.management.index'));

    expect($target->fresh()->is_active)->toBeTrue();
});

it('does not let a non super admin reset an override when that would grant sensitive access', function (?string $reset) {
    // Only Director (and Super Admin) defaults include staff_management, so a
    // reset can only re-grant it on a Director whose default was revoked. A
    // nurse holding staff_management by override is the actor, so the refusal
    // can't come from the actor being a Director.
    $target = staffOf(staffUser(Role::DIRECTOR));
    ClinicStaffPermission::create([
        'clinic_staff_id' => $target->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => false,
    ]);
    $actor = staffUser(Role::NURSE);
    ClinicStaffPermission::create([
        'clinic_staff_id' => staffOf($actor)->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => true,
    ]);

    $this->actingAs($actor)
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::STAFF_MANAGEMENT => $reset],
        ])
        ->assertForbidden();

    expect($target->permissionOverrides()->where('permission_key', Permission::STAFF_MANAGEMENT)->value('granted'))->toBeFalse();
})->with(['default' => ['default'], 'null' => [null]]);

it('does not let a sensitive override submitted as null bypass authorization', function () {
    $target = staffOf(staffUser(Role::NURSE));
    ClinicStaffPermission::create([
        'clinic_staff_id' => $target->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => true,
    ]);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::STAFF_MANAGEMENT => null],
        ])
        ->assertForbidden();

    expect($target->permissionOverrides()->where('permission_key', Permission::STAFF_MANAGEMENT)->value('granted'))->toBeTrue();
});

it('does not let a director change another director\'s role, status, or overrides', function (array $payload, string $route) {
    $peer = staffOf(staffUser(Role::DIRECTOR));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route($route, $peer), $payload)
        ->assertForbidden();

    $fresh = $peer->fresh();
    expect($fresh->role)->toBe(Role::DIRECTOR)
        ->and($fresh->is_active)->toBeTrue()
        ->and($fresh->permissionOverrides()->count())->toBe(0);
})->with([
    'deactivate' => [['is_active' => false], 'staff.management.update'],
    'demote' => [['role' => Role::PHYSICIAN], 'staff.management.update'],
    'promote' => [['role' => Role::SUPER_ADMIN], 'staff.management.update'],
    'demote via modal' => [['role' => Role::NURSE, 'overrides' => [Permission::INVENTORY => 'default']], 'staff.management.permissions.update'],
    'non-sensitive override' => [['overrides' => [Permission::INVENTORY => 'revoke']], 'staff.management.permissions.update'],
]);

it('does not let a director reactivate another director', function () {
    $peer = staffOf(staffUser(Role::DIRECTOR));
    $peer->forceFill(['is_active' => false])->save();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $peer), ['is_active' => true])
        ->assertForbidden();

    expect($peer->fresh()->is_active)->toBeFalse();
});

it('lets a super admin change a director\'s role and status', function () {
    $director = staffOf(staffUser(Role::DIRECTOR));

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('staff.management.update', $director), ['role' => Role::PHYSICIAN, 'is_active' => false])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $director->fresh();
    expect($fresh->role)->toBe(Role::PHYSICIAN)->and($fresh->is_active)->toBeFalse();
});

it('does not let the last active super admin delete their own account', function () {
    $superAdmin = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($superAdmin)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertForbidden();

    expect($superAdmin->fresh())->not->toBeNull()
        ->and(ClinicStaff::where('user_id', $superAdmin->id)->value('role'))->toBe(Role::SUPER_ADMIN);
    $this->assertAuthenticatedAs($superAdmin, 'web');
});

it('does not let any staff member delete their own account', function () {
    $nurse = staffUser(Role::NURSE);

    $this->actingAs($nurse)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertForbidden();

    expect($nurse->fresh())->not->toBeNull()
        ->and(ClinicStaff::where('user_id', $nurse->id)->exists())->toBeTrue();
});

it('does not let a non super admin modify a super admin account', function (array $payload, string $route) {
    staffUser(Role::SUPER_ADMIN); // a second one, so the last-admin rule is not what refuses this
    $superAdmin = staffOf(staffUser(Role::SUPER_ADMIN));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route($route, $superAdmin), $payload)
        ->assertForbidden();

    $fresh = $superAdmin->fresh();
    expect($fresh->role)->toBe(Role::SUPER_ADMIN)
        ->and($fresh->is_active)->toBeTrue()
        ->and($fresh->permissionOverrides()->count())->toBe(0);
})->with([
    'demote' => [['role' => Role::NURSE], 'staff.management.update'],
    'deactivate' => [['is_active' => false], 'staff.management.update'],
    'revoke access' => [['overrides' => [Permission::STAFF_MANAGEMENT => 'revoke']], 'staff.management.permissions.update'],
]);

it('refuses to demote or deactivate the last active super admin', function (array $payload, string $route) {
    // Through ordinary requests this can't be reached — the acting Super Admin
    // is always "another" active one, and acting on yourself is refused. The
    // guard exists for the race where a concurrent request has already demoted
    // the actor: their session still says Super Admin, the database does not.
    $last = staffOf(staffUser(Role::SUPER_ADMIN));
    $inactive = staffOf(staffUser(Role::SUPER_ADMIN));
    $inactive->forceFill(['is_active' => false])->save(); // inactive ones don't count

    $actor = staffUser(Role::SUPER_ADMIN);
    $actor->load('clinicStaff');
    ClinicStaff::whereKey($actor->clinicStaff->id)->update(['role' => Role::DIRECTOR]);

    $this->actingAs($actor)
        ->patchJson(route($route, $last), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $fresh = $last->fresh();
    expect($fresh->role)->toBe(Role::SUPER_ADMIN)->and($fresh->is_active)->toBeTrue();
})->with([
    'demote' => [['role' => Role::DIRECTOR], 'staff.management.update'],
    'deactivate' => [['is_active' => false], 'staff.management.update'],
    'demote via modal' => [['role' => Role::NURSE, 'overrides' => [Permission::INVENTORY => 'default']], 'staff.management.permissions.update'],
]);

it('lets a super admin manage other accounts, including demoting a super admin when another remains', function () {
    $actor = staffUser(Role::SUPER_ADMIN);
    $otherSuperAdmin = staffOf(staffUser(Role::SUPER_ADMIN));
    $nurse = staffOf(staffUser(Role::NURSE));

    $this->actingAs($actor)
        ->patch(route('staff.management.update', $otherSuperAdmin), ['role' => Role::DIRECTOR])
        ->assertRedirect(route('staff.management.index'));

    $this->actingAs($actor)
        ->patch(route('staff.management.permissions.update', $nurse), [
            'overrides' => [...untouchedOverrides(), Permission::STAFF_MANAGEMENT => 'grant'],
        ])
        ->assertRedirect(route('staff.management.index'));

    $this->actingAs($actor)
        ->patch(route('staff.management.update', $nurse), ['role' => Role::SUPER_ADMIN])
        ->assertRedirect(route('staff.management.index'));

    $this->actingAs($actor)
        ->post(route('staff.management.store'), [
            'name' => 'Another Admin',
            'email' => 'another-admin@example.test',
            'employee_id' => 'NEW-3',
            'role' => Role::SUPER_ADMIN,
        ])
        ->assertRedirect(route('staff.management.index'));

    expect($otherSuperAdmin->fresh()->role)->toBe(Role::DIRECTOR)
        ->and($nurse->fresh()->role)->toBe(Role::SUPER_ADMIN)
        ->and($nurse->permissionOverrides()->where('granted', true)->count())->toBe(1)
        ->and(ClinicStaff::where('employee_id', 'NEW-3')->value('role'))->toBe(Role::SUPER_ADMIN);
});

it('still lets a director deactivate and reassign ordinary staff', function () {
    $target = staffOf(staffUser(Role::NURSE));

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target), ['role' => Role::PHYSICIAN, 'is_active' => false])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $target->fresh();
    expect($fresh->role)->toBe(Role::PHYSICIAN)->and($fresh->is_active)->toBeFalse();
});

it('does not let a director reset another director\'s password', function () {
    $peer = staffOf(staffUser(Role::DIRECTOR));
    $hashBefore = $peer->user->password;

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.password.reset', $peer), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertForbidden();

    expect($peer->user->fresh()->password)->toBe($hashBefore);
});

it('lets a super admin reset a director\'s password', function () {
    $director = staffOf(staffUser(Role::DIRECTOR));

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('staff.management.password.reset', $director), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertRedirect(route('staff.management.index'));

    expect(\Illuminate\Support\Facades\Hash::check('N3w-Str0ng-Pass!', $director->user->fresh()->password))->toBeTrue();
});

it('refuses to revoke staff management from the last super admin who still has it', function () {
    // Like the demotion race above: through ordinary requests the acting
    // Super Admin always still holds staff_management (or the route would
    // have refused them), so they'd count as the one that remains. The guard
    // is for a concurrent request having just revoked it from the actor — the
    // session still says they have it, the database does not.
    $target = staffOf(staffUser(Role::SUPER_ADMIN));

    $actor = staffUser(Role::SUPER_ADMIN);
    $actor->load('clinicStaff.permissionOverrides');
    ClinicStaffPermission::create([
        'clinic_staff_id' => $actor->clinicStaff->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => false,
    ]);

    $this->actingAs($actor)
        ->patchJson(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::STAFF_MANAGEMENT => 'revoke'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $fresh = $target->fresh();
    expect($fresh->role)->toBe(Role::SUPER_ADMIN)
        ->and($fresh->is_active)->toBeTrue()
        ->and($fresh->permissionOverrides()->count())->toBe(0);
});

it('lets a super admin revoke another super admin\'s staff management while they keep it', function () {
    $target = staffOf(staffUser(Role::SUPER_ADMIN));

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('staff.management.permissions.update', $target), [
            'overrides' => [Permission::STAFF_MANAGEMENT => 'revoke'],
        ])
        ->assertRedirect(route('staff.management.index'));

    expect($target->permissionOverrides()->where('permission_key', Permission::STAFF_MANAGEMENT)->value('granted'))->toBeFalse();
});

it('does not count an active super admin without staff management toward the last-admin rule', function () {
    // $other is an active Super Admin but has staff_management revoked, so it
    // can't keep Staff Management reachable; demoting $last must be refused.
    $last = staffOf(staffUser(Role::SUPER_ADMIN));
    $other = staffOf(staffUser(Role::SUPER_ADMIN));
    ClinicStaffPermission::create([
        'clinic_staff_id' => $other->id,
        'permission_key' => Permission::STAFF_MANAGEMENT,
        'granted' => false,
    ]);

    $actor = staffUser(Role::SUPER_ADMIN);
    $actor->load('clinicStaff.permissionOverrides');
    ClinicStaff::whereKey($actor->clinicStaff->id)->update(['role' => Role::DIRECTOR]);

    $this->actingAs($actor)
        ->patchJson(route('staff.management.update', $last), ['role' => Role::DIRECTOR])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    expect($last->fresh()->role)->toBe(Role::SUPER_ADMIN);
});

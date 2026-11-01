<?php

use App\Models\ClinicStaff;
use App\Models\User;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/*
 * Delegation: a non-Super-Admin may only add explicit grants of permissions
 * they hold, and branch-scoped staff may only place staff in their own
 * branch. New accounts are never All Branches by omission.
 */

function dlgOverrides(array $states = []): array
{
    return [...array_fill_keys(Permission::ALL, 'default'), ...$states];
}

function dlgBranchStaff(string $role, ?string $branch): User
{
    $user = staffUser($role);
    $user->clinicStaff->update(['clinic_branch' => $branch]);

    return $user->fresh();
}

function dlgGrant(User $actor, ClinicStaff $target, array $states)
{
    return test()->actingAs($actor)
        ->patch(route('staff.management.permissions.update', $target), ['overrides' => dlgOverrides($states)]);
}

function dlgNewStaffPayload(array $extra = []): array
{
    return ['name' => 'New Staff', 'email' => 'new.staff@example.test', 'employee_id' => 'DLG-1', 'role' => Role::NURSE, ...$extra];
}

// --- Permission delegation ---------------------------------------------------

it('does not let a director grant clinic_management, which directors do not hold', function () {
    $nurse = staffUser(Role::NURSE)->clinicStaff;

    dlgGrant(staffUser(Role::DIRECTOR), $nurse, [Permission::CLINIC_MANAGEMENT => 'grant'])->assertForbidden();

    expect($nurse->permissionOverrides()->count())->toBe(0);
});

it('does not let a director grant any permission they do not hold', function () {
    $director = staffUser(Role::DIRECTOR);
    $lacking = array_diff(Permission::ALL, app(PermissionResolver::class)->resolve($director->clinicStaff));

    expect($lacking)->not->toBeEmpty();

    foreach ($lacking as $permission) {
        $nurse = staffUser(Role::NURSE)->clinicStaff;
        dlgGrant($director, $nurse, [$permission => 'grant'])->assertForbidden();
        expect($nurse->permissionOverrides()->count())->toBe(0);
    }
});

it('lets a director grant permissions they hold', function (string $permission) {
    $physician = staffUser(Role::PHYSICIAN)->clinicStaff;

    dlgGrant(staffUser(Role::DIRECTOR), $physician, [$permission => 'grant'])->assertRedirect(route('staff.management.index'));

    expect(app(PermissionResolver::class)->has($physician->fresh(), $permission))->toBeTrue();
})->with([Permission::SYSTEM_SETTINGS, Permission::INVENTORY, Permission::PATIENT_ACCOUNT_ADMIN]);

it('lets a director revoke permissions, including ones they do not hold', function () {
    $nurse = staffUser(Role::NURSE)->clinicStaff;

    // dispensing is a nurse default that directors do not hold.
    dlgGrant(staffUser(Role::DIRECTOR), $nurse, [Permission::DISPENSING => 'revoke', Permission::INVENTORY => 'revoke'])
        ->assertRedirect(route('staff.management.index'));

    $resolved = app(PermissionResolver::class)->resolve($nurse->fresh());
    expect($resolved)->not->toContain(Permission::DISPENSING)
        ->and($resolved)->not->toContain(Permission::INVENTORY);
});

it('does not fail an unchanged save because of a role default the director lacks', function () {
    $nurse = staffUser(Role::NURSE)->clinicStaff;

    // Nurse defaults include dispensing; the Manage modal re-sends everything.
    dlgGrant(staffUser(Role::DIRECTOR), $nurse, [])->assertRedirect(route('staff.management.index'));
    // Resetting a revoked default restores the role bundle, not a new grant.
    $nurse->permissionOverrides()->create(['permission_key' => Permission::DISPENSING, 'granted' => false]);
    dlgGrant(staffUser(Role::DIRECTOR), $nurse, [Permission::DISPENSING => 'default'])->assertRedirect(route('staff.management.index'));

    expect(app(PermissionResolver::class)->has($nurse->fresh(), Permission::DISPENSING))->toBeTrue();
});

it('does not fail a re-save of an explicit grant a super admin made earlier', function () {
    $nurse = staffUser(Role::NURSE)->clinicStaff;
    dlgGrant(staffUser(Role::SUPER_ADMIN), $nurse, [Permission::CLINIC_MANAGEMENT => 'grant'])->assertRedirect();

    // The director changes something else; the existing grant is re-sent.
    dlgGrant(staffUser(Role::DIRECTOR), $nurse, [Permission::CLINIC_MANAGEMENT => 'grant', Permission::INVENTORY => 'revoke'])
        ->assertRedirect(route('staff.management.index'));

    $resolved = app(PermissionResolver::class)->resolve($nurse->fresh());
    expect($resolved)->toContain(Permission::CLINIC_MANAGEMENT)
        ->and($resolved)->not->toContain(Permission::INVENTORY);
});

it('lets a super admin grant and revoke every non-sensitive permission', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    $nurse = staffUser(Role::NURSE)->clinicStaff;
    $all = array_diff(Permission::ALL, [Permission::STAFF_MANAGEMENT]);

    dlgGrant($admin, $nurse, array_fill_keys($all, 'grant'))->assertRedirect();
    expect(array_diff($all, app(PermissionResolver::class)->resolve($nurse->fresh())))->toBe([]);

    dlgGrant($admin, $nurse, array_fill_keys($all, 'revoke'))->assertRedirect();
    expect(array_intersect($all, app(PermissionResolver::class)->resolve($nurse->fresh())))->toBe([]);
});

it('does not let a director build a second account with more access than their own', function () {
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('staff.management.store'), dlgNewStaffPayload(['clinic_branch' => null]))
        ->assertRedirect(route('staff.management.index'));
    $puppet = ClinicStaff::where('employee_id', 'DLG-1')->sole();

    // They can set its password (an ordinary nurse)...
    $this->actingAs($director)
        ->patch(route('staff.management.password.reset', $puppet), ['password' => 'Puppet-Pass-123!', 'password_confirmation' => 'Puppet-Pass-123!'])
        ->assertRedirect();

    // ...but cannot load it with anything they do not hold themselves.
    dlgGrant($director, $puppet, [
        Permission::CLINIC_MANAGEMENT => 'grant',
        Permission::CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT => 'grant',
    ])->assertForbidden();
    // Nor by changing its role to one that carries sensitive access.
    $this->actingAs($director)->patch(route('staff.management.update', $puppet), ['role' => Role::DIRECTOR])->assertForbidden();

    $held = app(PermissionResolver::class)->resolve($director->clinicStaff);
    $puppetHas = app(PermissionResolver::class)->resolve($puppet->fresh());
    // Only the nurse role bundle beyond the director's own set.
    expect(array_values(array_diff($puppetHas, $held)))->toBe(array_values(array_diff(Role::DEFAULT_PERMISSIONS[Role::NURSE], $held)));
});

it('does not let a branch-scoped staff manager move staff out of their branch', function (?string $to) {
    $director = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic');
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;

    $this->actingAs($director)->patch(route('staff.management.update', $nurse), ['clinic_branch' => $to])->assertForbidden();

    expect($nurse->fresh()->clinic_branch)->toBe('ST Clinic');
})->with(['another branch' => 'SV Clinic', 'All Branches' => null]);

it('still lets a global director assign any branch, All Branches included', function () {
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;

    $this->actingAs(staffUser(Role::DIRECTOR))->patch(route('staff.management.update', $nurse), ['clinic_branch' => null])
        ->assertRedirect(route('staff.management.index'));

    expect($nurse->fresh()->clinic_branch)->toBeNull();
});

// --- Director-to-Director branch changes -------------------------------------

it('does not let a director change another director\'s branch', function (string $route) {
    $other = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic')->clinicStaff;
    $payload = $route === 'staff.management.permissions.update'
        ? ['clinic_branch' => 'SV Clinic', 'overrides' => dlgOverrides()]
        : ['clinic_branch' => 'SV Clinic'];

    $this->actingAs(staffUser(Role::DIRECTOR))->patch(route($route, $other), $payload)->assertForbidden();

    expect($other->fresh()->clinic_branch)->toBe('ST Clinic');
})->with(['staff.management.update', 'staff.management.permissions.update']);

it('lets a super admin change a director\'s branch', function () {
    $other = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic')->clinicStaff;

    $this->actingAs(staffUser(Role::SUPER_ADMIN))->patch(route('staff.management.update', $other), ['clinic_branch' => 'SV Clinic'])
        ->assertRedirect(route('staff.management.index'));

    expect($other->fresh()->clinic_branch)->toBe('SV Clinic');
});

it('still lets a director re-save another director unchanged', function () {
    $other = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic')->clinicStaff;

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.permissions.update', $other), ['clinic_branch' => 'ST Clinic', 'overrides' => dlgOverrides()])
        ->assertRedirect(route('staff.management.index'));
});

// --- New staff creation ------------------------------------------------------

it('creates staff in a branch-scoped creator\'s own branch', function () {
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->post(route('staff.management.store'), dlgNewStaffPayload())
        ->assertRedirect(route('staff.management.index'));

    expect(ClinicStaff::where('employee_id', 'DLG-1')->value('clinic_branch'))->toBe('ST Clinic');
});

it('does not let a branch-scoped creator choose another branch or All Branches', function (?string $branch) {
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->post(route('staff.management.store'), dlgNewStaffPayload(['clinic_branch' => $branch]))
        ->assertForbidden();

    expect(ClinicStaff::where('employee_id', 'DLG-1')->exists())->toBeFalse();
})->with(['another branch' => 'SV Clinic', 'All Branches' => null]);

it('does not let a global non-super-admin create an All Branches account by omitting the branch', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('staff.management.store'), dlgNewStaffPayload())
        ->assertSessionHasErrors('clinic_branch');

    expect(ClinicStaff::where('employee_id', 'DLG-1')->exists())->toBeFalse();
});

it('lets a global director choose a branch, or All Branches explicitly', function (?string $branch) {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('staff.management.store'), dlgNewStaffPayload(['clinic_branch' => $branch]))
        ->assertRedirect(route('staff.management.index'));

    expect(ClinicStaff::where('employee_id', 'DLG-1')->value('clinic_branch'))->toBe($branch);
})->with(['a branch' => 'SV Clinic', 'All Branches' => null]);

it('lets a super admin create an All Branches account, explicitly or by omission', function (array $extra) {
    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->post(route('staff.management.store'), dlgNewStaffPayload($extra))
        ->assertRedirect(route('staff.management.index'));

    expect(ClinicStaff::where('employee_id', 'DLG-1')->value('clinic_branch'))->toBeNull();
})->with(['explicit' => [['clinic_branch' => null]], 'omitted' => [[]]]);

it('keeps branch validation on creation', function (string $branch) {
    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->post(route('staff.management.store'), dlgNewStaffPayload(['clinic_branch' => $branch]))
        ->assertSessionHasErrors('clinic_branch');

    expect(ClinicStaff::where('employee_id', 'DLG-1')->exists())->toBeFalse();
})->with(['unknown' => 'Nowhere Clinic']);

// --- Branch-scoped administrators: everyday workflows ------------------------

it('lets a branch-scoped director save the Manage modal for own-branch staff, re-sending the unchanged branch', function () {
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;

    // The modal always sends role, branch, and every override together.
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->patch(route('staff.management.permissions.update', $nurse), [
            'role' => Role::PHYSICIAN,
            'clinic_branch' => 'ST Clinic',
            'overrides' => dlgOverrides([Permission::INVENTORY => 'grant']),
        ])->assertRedirect(route('staff.management.index'));

    $fresh = $nurse->fresh();
    expect($fresh->role)->toBe(Role::PHYSICIAN)
        ->and($fresh->clinic_branch)->toBe('ST Clinic')
        ->and(app(PermissionResolver::class)->has($fresh, Permission::INVENTORY))->toBeTrue();
});

it('lets a branch-scoped director toggle active status, which sends no branch', function () {
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;
    $director = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic');

    $this->actingAs($director)->patch(route('staff.management.update', $nurse), ['is_active' => false])
        ->assertRedirect(route('staff.management.index'));
    $this->actingAs($director)->patch(route('staff.management.update', $nurse), ['is_active' => true])
        ->assertRedirect(route('staff.management.index'));

    expect($nurse->fresh()->is_active)->toBeTrue()->and($nurse->fresh()->clinic_branch)->toBe('ST Clinic');
});

it('does not let a branch-scoped director touch staff outside their branch, even unchanged', function (?string $branch, string $route, array $payload) {
    $nurse = dlgBranchStaff(Role::NURSE, $branch)->clinicStaff;

    // Hand-built requests, including ones that change nothing or try to pull
    // the account into the director's own branch.
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->patch(route($route, $nurse), $payload)
        ->assertForbidden();

    $fresh = $nurse->fresh();
    expect($fresh->clinic_branch)->toBe($branch)
        ->and($fresh->role)->toBe(Role::NURSE)
        ->and($fresh->is_active)->toBeTrue()
        ->and($fresh->permissionOverrides()->count())->toBe(0);
})->with([
    'another branch' => 'SV Clinic',
    'All Branches' => null,
])->with([
    'status' => ['staff.management.update', ['is_active' => false]],
    'role' => ['staff.management.update', ['role' => Role::PHYSICIAN]],
    'pull into own branch' => ['staff.management.update', ['clinic_branch' => 'ST Clinic']],
    'unchanged modal save' => ['staff.management.permissions.update', ['overrides' => dlgOverrides()]],
    'revoke' => ['staff.management.permissions.update', ['overrides' => [Permission::REPORTS => 'revoke']]],
]);

it('does not let a branch-scoped director reset a password outside their branch', function (?string $branch) {
    $nurse = dlgBranchStaff(Role::NURSE, $branch);
    $before = $nurse->password;

    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->patch(route('staff.management.password.reset', $nurse->clinicStaff), ['password' => 'Takeover-Pass-1!', 'password_confirmation' => 'Takeover-Pass-1!'])
        ->assertForbidden();

    expect($nurse->fresh()->password)->toBe($before);
})->with(['another branch' => 'SV Clinic', 'All Branches' => null]);

it('lets a branch-scoped director reset an own-branch password', function () {
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic');

    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->patch(route('staff.management.password.reset', $nurse->clinicStaff), ['password' => 'Own-Branch-Pass-1!', 'password_confirmation' => 'Own-Branch-Pass-1!'])
        ->assertRedirect(route('staff.management.index'));

    expect(Hash::check('Own-Branch-Pass-1!', $nurse->fresh()->password))->toBeTrue();
});

it('lets global directors and super admins manage staff in any branch', function (string $actorRole, ?string $branch) {
    $actor = staffUser($actorRole);
    $nurse = dlgBranchStaff(Role::NURSE, $branch);

    $this->actingAs($actor)->patch(route('staff.management.update', $nurse->clinicStaff), ['role' => Role::PHYSICIAN])
        ->assertRedirect(route('staff.management.index'));
    $this->actingAs($actor)->patch(route('staff.management.update', $nurse->clinicStaff), ['clinic_branch' => 'CS Clinic'])
        ->assertRedirect(route('staff.management.index'));
    $this->actingAs($actor)
        ->patch(route('staff.management.password.reset', $nurse->clinicStaff), ['password' => 'Global-Pass-123!', 'password_confirmation' => 'Global-Pass-123!'])
        ->assertRedirect(route('staff.management.index'));

    $fresh = $nurse->fresh();
    expect($fresh->clinicStaff->role)->toBe(Role::PHYSICIAN)
        ->and($fresh->clinicStaff->clinic_branch)->toBe('CS Clinic')
        ->and(Hash::check('Global-Pass-123!', $fresh->password))->toBeTrue();
})->with([Role::DIRECTOR, Role::SUPER_ADMIN])->with(['another branch' => 'SV Clinic', 'All Branches' => null]);

it('judges scope by assigned branch, not role: a global director can manage another director within the role rules', function () {
    $other = dlgBranchStaff(Role::DIRECTOR, 'SV Clinic')->clinicStaff;
    $globalDirector = staffUser(Role::DIRECTOR);

    // Within scope: the Manage modal for another director saves unchanged.
    $this->actingAs($globalDirector)
        ->patch(route('staff.management.permissions.update', $other), ['clinic_branch' => 'SV Clinic', 'overrides' => dlgOverrides()])
        ->assertRedirect(route('staff.management.index'));
    // The existing Director-vs-Director rules still apply.
    $this->actingAs($globalDirector)->patch(route('staff.management.update', $other), ['is_active' => false])->assertForbidden();
    $this->actingAs($globalDirector)
        ->patch(route('staff.management.password.reset', $other), ['password' => 'Director-Pass-1!', 'password_confirmation' => 'Director-Pass-1!'])
        ->assertForbidden();

    // A branch-scoped director cannot even re-save a director in another branch.
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))
        ->patch(route('staff.management.permissions.update', $other), ['clinic_branch' => 'SV Clinic', 'overrides' => dlgOverrides()])
        ->assertForbidden();

    expect($other->fresh()->is_active)->toBeTrue();
});

it('marks only in-scope rows as manageable on the staff list', function () {
    $own = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;
    $other = dlgBranchStaff(Role::NURSE, 'SV Clinic')->clinicStaff;
    $global = dlgBranchStaff(Role::NURSE, null)->clinicStaff;

    $rows = fn ($actor) => collect($this->actingAs($actor)->get(route('staff.management.index'))
        ->viewData('page')['props']['staff'])->keyBy('id');

    $scoped = $rows(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'));
    // Out-of-scope rows are not sent at all, so there is no flag to read.
    expect($scoped[$own->id]['canManage'])->toBeTrue()
        ->and($scoped)->not->toHaveKey($other->id)
        ->and($scoped)->not->toHaveKey($global->id);

    $everywhere = $rows(staffUser(Role::DIRECTOR));
    expect($everywhere[$other->id]['canManage'])->toBeTrue()
        ->and($everywhere[$global->id]['canResetPassword'])->toBeTrue();
});

it('shows a branch-scoped creator their branch as fixed, and global creators a free choice', function () {
    $this->actingAs(dlgBranchStaff(Role::DIRECTOR, 'ST Clinic'))->get(route('staff.management.create'))
        ->assertInertia(fn ($page) => $page->where('lockedBranch', 'ST Clinic'));

    $this->actingAs(staffUser(Role::DIRECTOR))->get(route('staff.management.create'))
        ->assertInertia(fn ($page) => $page->where('lockedBranch', null)->has('branches'));

    $this->actingAs(dlgBranchStaff(Role::SUPER_ADMIN, 'ST Clinic'))->get(route('staff.management.create'))
        ->assertInertia(fn ($page) => $page->where('lockedBranch', null));
});

it('leaves a branch-scoped super admin unrestricted', function () {
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;

    $this->actingAs(dlgBranchStaff(Role::SUPER_ADMIN, 'ST Clinic'))
        ->patch(route('staff.management.update', $nurse), ['clinic_branch' => null])
        ->assertRedirect(route('staff.management.index'));

    expect($nurse->fresh()->clinic_branch)->toBeNull();
});

// --- Staff list visibility ---------------------------------------------------

function dlgVisibleStaff($test, User $viewer): Collection
{
    return collect($test->actingAs($viewer)->get(route('staff.management.index'))
        ->assertOk()
        ->viewData('page')['props']['staff'])->keyBy('id');
}

it('shows a branch-scoped director only their own branch\'s staff, never their details', function () {
    $viewer = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic');
    $own = dlgBranchStaff(Role::NURSE, 'ST Clinic');
    $other = dlgBranchStaff(Role::NURSE, 'SV Clinic');
    $global = dlgBranchStaff(Role::PHYSICIAN, null);

    $response = $this->actingAs($viewer)->get(route('staff.management.index'))->assertOk();
    $rows = collect($response->viewData('page')['props']['staff'])->keyBy('id');

    expect($rows->keys()->sort()->values()->all())->toBe(collect([$viewer->clinicStaff->id, $own->clinicStaff->id])->sort()->values()->all())
        ->and($rows->pluck('clinic_branch')->unique()->all())->toBe(['ST Clinic']);

    // Out-of-scope names and emails are not in the page payload at all.
    $payload = json_encode($response->viewData('page'));
    foreach ([$other, $global] as $hidden) {
        expect($payload)->not->toContain($hidden->email);
    }

    // The total the page shows is the payload length, so it is scoped too.
    expect($rows)->toHaveCount(2);
});

it('keeps the management flags right on the rows a branch-scoped director sees', function () {
    $viewer = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic');
    $nurse = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;
    $peer = dlgBranchStaff(Role::DIRECTOR, 'ST Clinic')->clinicStaff;

    $rows = dlgVisibleStaff($this, $viewer);

    expect($rows[$nurse->id]['canManage'])->toBeTrue()
        ->and($rows[$nurse->id]['canResetPassword'])->toBeTrue()
        // Another director in the same branch: in scope, but role rules still forbid a reset.
        ->and($rows[$peer->id]['canManage'])->toBeTrue()
        ->and($rows[$peer->id]['canResetPassword'])->toBeFalse();
});

it('shows global directors and super admins staff from every branch', function (string $role) {
    $st = dlgBranchStaff(Role::NURSE, 'ST Clinic')->clinicStaff;
    $sv = dlgBranchStaff(Role::NURSE, 'SV Clinic')->clinicStaff;
    $global = dlgBranchStaff(Role::PHYSICIAN, null)->clinicStaff;

    $rows = dlgVisibleStaff($this, staffUser($role));

    foreach ([$st, $sv, $global] as $member) {
        expect($rows)->toHaveKey($member->id)
            ->and($rows[$member->id]['canManage'])->toBeTrue();
    }
    expect($rows)->toHaveCount(ClinicStaff::count());
})->with([Role::DIRECTOR, Role::SUPER_ADMIN]);

it('shows a branch-scoped super admin every branch too', function () {
    $sv = dlgBranchStaff(Role::NURSE, 'SV Clinic')->clinicStaff;

    expect(dlgVisibleStaff($this, dlgBranchStaff(Role::SUPER_ADMIN, 'ST Clinic')))->toHaveKey($sv->id);
});

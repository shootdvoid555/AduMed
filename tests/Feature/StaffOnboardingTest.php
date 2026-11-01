<?php

use App\Models\ClinicStaff;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;

function createStaffAs(string $actorRole, string $role, string $email = 'new-nurse@example.test'): ClinicStaff
{
    test()->actingAs(staffUser($actorRole))
        ->post(route('staff.management.store'), [
            'name' => 'New Staff',
            'email' => $email,
            'employee_id' => 'ONB-'.md5($email),
            'role' => $role,
            // Global creators must choose a branch; null is All Branches.
            'clinic_branch' => null,
        ])
        ->assertRedirect(route('staff.management.index'))
        ->assertSessionHasNoErrors();

    auth()->logout();

    return ClinicStaff::with('user')->where('employee_id', 'ONB-'.md5($email))->firstOrFail();
}

it('does not give a new staff account the old shared default password', function (string $actorRole) {
    $staff = createStaffAs($actorRole, Role::NURSE);

    expect(Hash::check('password', $staff->user->password))->toBeFalse();
})->with([Role::SUPER_ADMIN, Role::DIRECTOR]);

it('gives every new staff account a distinct password hash', function () {
    $first = createStaffAs(Role::SUPER_ADMIN, Role::NURSE, 'first@example.test');
    $second = createStaffAs(Role::SUPER_ADMIN, Role::NURSE, 'second@example.test');

    expect($first->user->password)->not->toBe($second->user->password)
        ->and(Hash::check('password', $second->user->password))->toBeFalse();
});

it('refuses a login with the old default password for a new staff account', function () {
    createStaffAs(Role::SUPER_ADMIN, Role::NURSE);

    $this->post('/login', ['email' => 'new-nurse@example.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('web');
});

it('creates the account with the requested role, active, and with role-default permissions', function () {
    $staff = createStaffAs(Role::SUPER_ADMIN, Role::NURSE);

    expect($staff->role)->toBe(Role::NURSE)
        ->and($staff->is_active)->toBeTrue()
        ->and($staff->permissionOverrides()->count())->toBe(0)
        ->and(app(PermissionResolver::class)->resolve($staff->fresh()))
        ->toEqualCanonicalizing(app(PermissionResolver::class)->resolveFor(Role::NURSE, []));
});

it('lets the new staff member sign in once an admin sets their first password', function (string $actorRole) {
    $staff = createStaffAs($actorRole, Role::NURSE);

    $this->actingAs(staffUser($actorRole))
        ->patch(route('staff.management.password.reset', $staff), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertRedirect(route('staff.management.index'))
        ->assertSessionHasNoErrors();

    auth()->logout();

    $this->post('/login', ['email' => 'new-nurse@example.test', 'password' => 'N3w-Str0ng-Pass!'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($staff->user->fresh(), 'web');
})->with([Role::SUPER_ADMIN, Role::DIRECTOR]);

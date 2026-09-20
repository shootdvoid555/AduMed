<?php

use App\Models\ClinicStaff;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;

function resetTarget(string $role = Role::NURSE): ClinicStaff
{
    return staffUser($role)->clinicStaff;
}

it('has no self-service forgot password for clinic staff', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'a@example.com'])->assertNotFound();
    $this->get('/reset-password/token')->assertNotFound();
    $this->post('/reset-password', [])->assertNotFound();

    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page->missing('canResetPassword'));
});

it('lets a super admin or director reset a staff password', function (string $role) {
    $target = resetTarget();

    $this->actingAs(staffUser($role))
        ->patch(route('staff.management.password.reset', $target), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertRedirect(route('staff.management.index'))
        ->assertSessionHasNoErrors();

    expect(Hash::check('N3w-Str0ng-Pass!', $target->user->fresh()->password))->toBeTrue();
})->with([Role::SUPER_ADMIN, Role::DIRECTOR]);

it('forbids every other role from resetting a staff password', function (string $role) {
    $target = resetTarget();
    $before = $target->user->password;

    $this->actingAs(staffUser($role))
        ->patch(route('staff.management.password.reset', $target), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertForbidden();

    expect($target->user->fresh()->password)->toBe($before);
})->with([Role::NURSE, Role::PHYSICIAN, Role::DENTIST]);

it('forbids a nurse from resetting even when granted staff management by override', function () {
    $nurse = staffUser(Role::NURSE);
    $nurse->clinicStaff->permissionOverrides()->create(['permission_key' => 'staff_management', 'granted' => true]);
    $target = resetTarget();

    $this->actingAs($nurse->fresh())
        ->patch(route('staff.management.password.reset', $target), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertForbidden();
});

it('does not let a director reset a super admin password', function () {
    $target = resetTarget(Role::SUPER_ADMIN);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.password.reset', $target), [
            'password' => 'N3w-Str0ng-Pass!',
            'password_confirmation' => 'N3w-Str0ng-Pass!',
        ])
        ->assertForbidden();
});

it('rejects weak or unconfirmed passwords', function () {
    $target = resetTarget();

    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->patch(route('staff.management.password.reset', $target), [
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
        ->assertSessionHasErrors('password');
});

it('exposes canResetPassword per staff member on the index only to authorized roles', function (string $role, bool $expected) {
    $target = resetTarget();

    $this->actingAs(staffUser($role))
        ->get(route('staff.management.index'))
        ->assertInertia(fn ($page) => $page->where(
            'staff',
            fn ($staff) => $staff->firstWhere('id', $target->id)['canResetPassword'] === $expected,
        ));
})->with([[Role::SUPER_ADMIN, true], [Role::DIRECTOR, true]]);

it('keeps patient forgot password available to logged-out patients', function () {
    $this->get(route('patient.password.request'))->assertSuccessful();
});

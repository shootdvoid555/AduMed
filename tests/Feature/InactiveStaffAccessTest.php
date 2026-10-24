<?php

use App\Models\ClinicStaff;
use App\Models\User;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function deactivate(User $user): void
{
    $user->clinicStaff->forceFill(['is_active' => false])->save();
}

function storedSession(string $id, ?string $userId): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $userId,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->timestamp,
    ]);
}

it('rejects login for an inactive staff member with the same error as a bad password', function () {
    $user = staffUser(Role::NURSE);
    deactivate($user);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);

    $this->assertGuest('web');
});

it('still lets an active staff member log in', function () {
    $user = staffUser(Role::NURSE);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user, 'web');
});

it('signs out an existing session once the account is deactivated', function (string $route) {
    $user = staffUser(Role::SUPER_ADMIN);
    $this->actingAs($user);
    deactivate($user);

    $this->get(route($route))->assertRedirect(route('login'));

    $this->assertGuest('web');
})->with(['clinical.triage.index', 'staff.management.index', 'profile.edit']);

it('answers a JSON request from a deactivated session with 401', function () {
    $user = staffUser(Role::NURSE);
    $this->actingAs($user);
    deactivate($user);

    $this->getJson(route('clinical.patient.suggest', ['q' => 'ab']))->assertUnauthorized();
});

it('resolves no permissions for an inactive staff member, whatever the role', function () {
    $resolver = app(PermissionResolver::class);
    $user = staffUser(Role::SUPER_ADMIN);

    expect($resolver->resolve($user->clinicStaff))->not->toBeEmpty();

    deactivate($user);

    expect($resolver->resolve($user->fresh()->clinicStaff))->toBe([]);
});

it('deletes only the deactivated staff member\'s stored sessions', function () {
    config(['session.driver' => 'database']);

    $target = staffUser(Role::NURSE);
    $other = staffUser(Role::NURSE);

    storedSession('target-session', (string) $target->id);
    storedSession('other-staff-session', (string) $other->id);
    storedSession('patient-session', '202400001');
    storedSession('guest-session', null);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target->clinicStaff), ['is_active' => false])
        ->assertRedirect(route('staff.management.index'));

    // The acting director's own request also writes a session row under the
    // database driver, so check the seeded rows by id rather than the table.
    $remaining = DB::table('sessions')
        ->whereIn('id', ['target-session', 'other-staff-session', 'patient-session', 'guest-session'])
        ->pluck('id')->sort()->values()->all();

    expect($target->clinicStaff->fresh()->is_active)->toBeFalse()
        ->and($remaining)->toBe(['guest-session', 'other-staff-session', 'patient-session']);
});

it('leaves sessions alone when an update does not deactivate the account', function (array $payload) {
    config(['session.driver' => 'database']);

    $target = staffUser(Role::NURSE);
    storedSession('target-session', (string) $target->id);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target->clinicStaff), $payload)
        ->assertRedirect(route('staff.management.index'));

    expect(DB::table('sessions')->where('id', 'target-session')->exists())->toBeTrue();
})->with([
    'role change' => [['role' => Role::PHYSICIAN]],
    'stays active' => [['is_active' => true]],
]);

it('lets a reactivated staff member log in again with a fresh session', function () {
    $target = staffUser(Role::NURSE);
    deactivate($target);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->patch(route('staff.management.update', $target->clinicStaff), ['is_active' => true]);

    expect($target->clinicStaff->fresh()->is_active)->toBeTrue();

    auth('web')->logout();

    $this->post('/login', ['email' => $target->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($target, 'web');
});

it('does not affect a user who has no clinic staff record', function () {
    $user = User::factory()->create();

    expect(ClinicStaff::where('user_id', $user->id)->exists())->toBeFalse();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user, 'web');
});

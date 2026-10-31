<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

function wrongPasswordUpdate(User $user)
{
    return test()->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);
}

function wrongPasswordConfirm(User $user)
{
    return test()->actingAs($user)->post('/confirm-password', ['password' => 'wrong-password']);
}

it('still accepts a valid password update as the sixth attempt in a minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        wrongPasswordUpdate($user)->assertSessionHasErrors('current_password');
    }

    test()->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

it('blocks the seventh password update attempt in a minute, even with the right password', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $_) {
        wrongPasswordUpdate($user)->assertRedirect('/profile');
    }

    test()->actingAs($user)->put('/password', [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertTooManyRequests();

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('still accepts a valid password confirmation as the sixth attempt in a minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        wrongPasswordConfirm($user)->assertSessionHasErrors('password');
    }

    test()->actingAs($user)->post('/confirm-password', ['password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

it('blocks the seventh password confirmation attempt in a minute, even with the right password', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $_) {
        wrongPasswordConfirm($user)->assertSessionHasErrors('password');
    }

    test()->actingAs($user)->post('/confirm-password', ['password' => 'password'])
        ->assertTooManyRequests();
});

it('keeps separate limits for the two endpoints', function () {
    $user = User::factory()->create();

    foreach (range(1, 6) as $_) {
        wrongPasswordUpdate($user);
    }
    wrongPasswordUpdate($user)->assertTooManyRequests();

    test()->actingAs($user)->post('/confirm-password', ['password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

it('limits each staff user separately', function () {
    $locked = User::factory()->create();
    $other = User::factory()->create();

    foreach (range(1, 6) as $_) {
        wrongPasswordConfirm($locked);
    }
    wrongPasswordConfirm($locked)->assertTooManyRequests();

    test()->actingAs($other)->post('/confirm-password', ['password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

it('still sends guests to the login page instead of throttling them', function () {
    test()->put('/password', [])->assertRedirect(route('login'));
    test()->post('/confirm-password', [])->assertRedirect(route('login'));
});

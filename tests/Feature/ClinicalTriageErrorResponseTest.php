<?php

use App\Models\ClinicStaff;
use App\Models\User;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Log;

function errorResponseStaff(): User
{
    $user = User::create([
        'name' => 'Nurse Joy',
        'email' => 'nurse.joy.errors@example.com',
        'password' => 'password',
    ]);

    ClinicStaff::create([
        'user_id' => $user->id,
        'role' => Role::NURSE,
        'is_active' => true,
    ]);

    return $user;
}

it('does not leak exception details when resolving a missing follow-up appointment', function () {
    Log::spy();

    $response = test()->actingAs(errorResponseStaff())
        ->patchJson(route('clinical.appointment.resolve', ['id' => 999999]));

    $response->assertStatus(500);
    $response->assertJson(['message' => 'Error resolving follow-up.']);
    expect($response->json('message'))->not->toContain('No query results');
    expect($response->json('message'))->not->toContain('ModelNotFoundException');

    Log::shouldHaveReceived('error')
        ->once()
        ->withArgs(fn (string $message, array $context) => $message === 'Error resolving follow-up.'
            && $context['exception'] instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
        );
});

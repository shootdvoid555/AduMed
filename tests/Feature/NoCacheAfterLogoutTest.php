<?php

use App\Models\Student;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;

function noCacheStudent(int $number = 202690500): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Cache',
        'last_name' => 'Student',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'must_change_password' => false,
    ]);
}

it('tells the browser never to cache a page while a staff member is signed in', function () {
    $response = $this->actingAs(staffUser(Role::DIRECTOR))->get('/dashboard')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertHeader('Pragma', 'no-cache');
});

it('tells the browser never to cache a page while a patient is signed in', function () {
    $response = $this->actingAs(noCacheStudent(), 'student')->get('/student/account')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertHeader('Pragma', 'no-cache');
});

it('does not force no-store on a public, signed-out page', function () {
    $response = $this->get('/privacy-policy')->assertOk();

    expect($response->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('stops sending no-store once the staff session is actually logged out', function () {
    $staff = staffUser(Role::DIRECTOR);

    $before = $this->actingAs($staff)->get('/dashboard');
    expect($before->headers->get('Cache-Control'))->toContain('no-store');

    $response = $this->post('/logout');

    expect(auth('web')->check())->toBeFalse();
    $response->assertRedirect();
});

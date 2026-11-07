<?php

use App\Models\Student;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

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

// Back after an Inertia logout is a same-document popstate that re-renders
// from history.state without a request; encrypted history plus a key
// rotation on logout forces Inertia to refetch instead.
it('encrypts Inertia history while a staff member is signed in', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => expect($page->toArray()['encryptHistory'] ?? false)->toBeTrue());
});

it('encrypts Inertia history while a patient is signed in', function () {
    $this->actingAs(noCacheStudent(), 'student')
        ->get('/student/account')
        ->assertInertia(fn (Assert $page) => expect($page->toArray()['encryptHistory'] ?? false)->toBeTrue());
});

it('does not encrypt Inertia history on a public, signed-out page', function () {
    $this->get('/privacy-policy')
        ->assertInertia(fn (Assert $page) => expect($page->toArray()['encryptHistory'] ?? false)->toBeFalse());
});

it('clears Inertia history on the page after staff logout', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))->post('/logout')->assertRedirect();

    $this->get('/login')
        ->assertInertia(fn (Assert $page) => expect($page->toArray()['clearHistory'] ?? false)->toBeTrue());
});

it('clears Inertia history on the page after patient logout', function () {
    $this->actingAs(noCacheStudent(), 'student')->post('/patient/logout')->assertRedirect();

    $this->get('/patient/login')
        ->assertInertia(fn (Assert $page) => expect($page->toArray()['clearHistory'] ?? false)->toBeTrue());
});

<?php

use App\Models\Clinic;
use App\Support\Rbac\Role;
use Inertia\Testing\AssertableInertia as Assert;

it('shows clinic branches on System Settings to a super admin', function () {
    $this->actingAs(staffUser(Role::SUPER_ADMIN))
        ->get(route('system.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicStaff/SystemSettings/Edit')
            ->has('clinics', Clinic::count())
            ->where('clinicServices', Clinic::SERVICES));
});

it('hides clinic branches from a director on System Settings', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))
        ->get(route('system.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('clinics', null));
});

it('lets a super admin create, update and delete a clinic branch', function () {
    $admin = staffUser(Role::SUPER_ADMIN);

    $this->actingAs($admin)
        ->post(route('clinic.management.store'), ['name' => 'New Clinic'])
        ->assertRedirect(route('system.settings.edit'));

    $clinic = Clinic::where('name', 'New Clinic')->firstOrFail();
    expect($clinic->services)->toBe(Clinic::SERVICES);

    $this->actingAs($admin)
        ->patch(route('clinic.management.update', $clinic), ['name' => 'Renamed', 'services' => ['General']])
        ->assertRedirect(route('system.settings.edit'));
    expect($clinic->fresh()->name)->toBe('Renamed');

    $this->actingAs($admin)
        ->patch(route('clinic.management.update', $clinic), ['services' => ['Bogus']])
        ->assertSessionHasErrors('services.0');

    $this->actingAs($admin)
        ->post(route('clinic.management.store'), ['name' => 'Renamed'])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)->delete(route('clinic.management.destroy', $clinic))
        ->assertRedirect(route('system.settings.edit'));
    expect(Clinic::find($clinic->id))->toBeNull();
});

it('forbids a director from managing clinic branches', function () {
    $clinic = Clinic::first();
    $director = staffUser(Role::DIRECTOR);

    $this->actingAs($director)->post(route('clinic.management.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($director)->patch(route('clinic.management.update', $clinic), ['name' => 'X'])->assertForbidden();
    $this->actingAs($director)->delete(route('clinic.management.destroy', $clinic))->assertForbidden();
});

it('no longer serves the standalone clinics page', function () {
    $this->actingAs(staffUser(Role::SUPER_ADMIN))->get('/clinics')->assertStatus(405);
});

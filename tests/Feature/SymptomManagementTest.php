<?php

use App\Models\BodyRegion;
use App\Models\Symptom;
use App\Support\Rbac\Role;

it('lets system settings staff edit a symptom name and regions', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $head = BodyRegion::where('key', 'head')->first();
    $chest = BodyRegion::where('key', 'chest')->first();
    $symptom = Symptom::create(['name' => 'Headache', 'normalized_name' => 'headache']);
    $symptom->bodyRegions()->attach($head);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.update', $symptom), [
            'name' => 'Severe Headache',
            'body_region_ids' => [$chest->id],
        ])
        ->assertOk();

    $symptom->refresh();
    expect($symptom->name)->toBe('Severe Headache');
    expect($symptom->bodyRegions->pluck('id')->all())->toBe([$chest->id]);
});

it('denies symptom management to staff without the system_settings permission', function () {
    $staff = staffUser(Role::NURSE);
    $symptom = Symptom::create(['name' => 'Headache', 'normalized_name' => 'headache', 'is_systemic' => true]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.update', $symptom), ['name' => 'Renamed'])
        ->assertForbidden();

    $this->actingAs($staff)
        ->getJson(route('system.settings.symptoms.index', ['all' => 1]))
        ->assertForbidden();
});

it('deactivates a symptom without deleting it, excluding it from future triage selection', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $symptom = Symptom::create(['name' => 'Fatigue', 'normalized_name' => 'fatigue', 'is_systemic' => true]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.deactivate', $symptom))
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($symptom->fresh()->is_active)->toBeFalse();
    expect(Symptom::count())->toBe(1);

    $nurse = staffUser(Role::NURSE);
    $response = $this->actingAs($nurse)
        ->getJson(route('clinical.symptoms.index', ['q' => 'fatigue']))
        ->assertOk();

    expect($response->json())->toBe([]);
});

it('reactivates a symptom', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $symptom = Symptom::create(['name' => 'Fatigue', 'normalized_name' => 'fatigue', 'is_systemic' => true, 'is_active' => false]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.activate', $symptom))
        ->assertOk()
        ->assertJsonPath('is_active', true);

    expect($symptom->fresh()->is_active)->toBeTrue();
});

it('refuses to activate an unclassified symptom (no region, not systemic)', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $symptom = Symptom::create(['name' => 'Imported Symptom', 'normalized_name' => 'imported symptom', 'is_active' => false, 'is_systemic' => false]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.activate', $symptom))
        ->assertStatus(422)
        ->assertJsonValidationErrors('body_region_ids');

    expect($symptom->fresh()->is_active)->toBeFalse();
});

it('allows activation once a region is assigned', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $head = BodyRegion::where('key', 'head')->first();
    $symptom = Symptom::create(['name' => 'Imported Symptom', 'normalized_name' => 'imported symptom', 'is_active' => false, 'is_systemic' => false]);
    $symptom->bodyRegions()->attach($head);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.activate', $symptom))
        ->assertOk()
        ->assertJsonPath('is_active', true);

    expect($symptom->fresh()->is_active)->toBeTrue();
});

it('allows activation once marked Systemic / General, with no region required', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $symptom = Symptom::create(['name' => 'Imported Symptom', 'normalized_name' => 'imported symptom', 'is_active' => false, 'is_systemic' => true]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.activate', $symptom))
        ->assertOk()
        ->assertJsonPath('is_active', true);

    expect($symptom->fresh()->is_active)->toBeTrue();
});

it('always allows deactivating a symptom regardless of its classification', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    $symptom = Symptom::create(['name' => 'Classified Symptom', 'normalized_name' => 'classified symptom', 'is_active' => true, 'is_systemic' => true]);

    $this->actingAs($staff)
        ->patchJson(route('system.settings.symptoms.deactivate', $symptom))
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect($symptom->fresh()->is_active)->toBeFalse();
});

it('returns nothing by default without region, search, or the explicit show-all flag', function () {
    $staff = staffUser(Role::SUPER_ADMIN);
    Symptom::create(['name' => 'Fatigue', 'normalized_name' => 'fatigue', 'is_systemic' => true]);

    $this->actingAs($staff)
        ->getJson(route('system.settings.symptoms.index'))
        ->assertOk()
        ->assertJson([]);

    $this->actingAs($staff)
        ->getJson(route('system.settings.symptoms.index', ['all' => 1]))
        ->assertJsonCount(1);
});

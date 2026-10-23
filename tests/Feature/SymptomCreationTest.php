<?php

use App\Models\BodyRegion;
use App\Models\Symptom;
use App\Support\Rbac\Role;

it('lets triage staff create a symptom from the catalog', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();

    $response = $this->actingAs($staff)
        ->postJson(route('clinical.symptoms.store'), [
            'name' => 'Dizziness',
            'body_region_ids' => [$head->id],
        ])
        ->assertCreated();

    expect(Symptom::where('normalized_name', 'dizziness')->exists())->toBeTrue();
    expect($response->json('body_region_ids'))->toBe([$head->id]);
});

it('immediately makes a newly created symptom visible to another request', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();

    $this->actingAs($staff)
        ->postJson(route('clinical.symptoms.store'), ['name' => 'Blurred Vision', 'body_region_ids' => [$head->id]])
        ->assertCreated();

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['body_region_id' => $head->id, 'q' => 'blurred']))
        ->assertOk();

    expect(collect($response->json())->pluck('name'))->toContain('Blurred Vision');
});

it('rejects a duplicate symptom name regardless of case or spacing', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();
    Symptom::create(['name' => 'Sore Throat', 'normalized_name' => Symptom::normalizeName('Sore Throat')]);

    $this->actingAs($staff)
        ->postJson(route('clinical.symptoms.store'), ['name' => '  sore   throat  ', 'body_region_ids' => [$head->id]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');

    expect(Symptom::where('normalized_name', 'sore throat')->count())->toBe(1);
});

it('requires a symptom to be systemic or linked to at least one region', function () {
    $staff = staffUser(Role::NURSE);

    $this->actingAs($staff)
        ->postJson(route('clinical.symptoms.store'), ['name' => 'Unassignable'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('body_region_ids');
});

it('lets a systemic symptom be created without any region', function () {
    $staff = staffUser(Role::NURSE);

    $this->actingAs($staff)
        ->postJson(route('clinical.symptoms.store'), ['name' => 'Fatigue', 'is_systemic' => true])
        ->assertCreated();

    expect(Symptom::where('normalized_name', 'fatigue')->first()?->is_systemic)->toBeTrue();
});

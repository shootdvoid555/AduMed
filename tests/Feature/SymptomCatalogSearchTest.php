<?php

use App\Models\BodyRegion;
use App\Models\Symptom;
use App\Support\Rbac\Role;

it('filters symptoms by body region, including systemic ones', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();
    $chest = BodyRegion::where('key', 'chest')->first();

    $headache = Symptom::create(['name' => 'Headache', 'normalized_name' => 'headache']);
    $headache->bodyRegions()->attach($head);

    $coughing = Symptom::create(['name' => 'Coughing', 'normalized_name' => 'coughing']);
    $coughing->bodyRegions()->attach($chest);

    $fever = Symptom::create(['name' => 'Fever', 'normalized_name' => 'fever', 'is_systemic' => true]);

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['body_region_id' => $head->id]))
        ->assertOk();

    $names = collect($response->json())->pluck('name');

    expect($names)->toContain('Headache', 'Fever')
        ->and($names)->not->toContain('Coughing');
});

it('searches symptoms by name', function () {
    $staff = staffUser(Role::NURSE);
    Symptom::create(['name' => 'Sore Throat', 'normalized_name' => 'sore throat']);
    Symptom::create(['name' => 'Fever', 'normalized_name' => 'fever', 'is_systemic' => true]);

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['q' => 'sore']))
        ->assertOk();

    expect(collect($response->json())->pluck('name'))->toEqual(collect(['Sore Throat']));
});

it('excludes inactive symptoms from triage search', function () {
    $staff = staffUser(Role::NURSE);
    Symptom::create(['name' => 'Fatigue', 'normalized_name' => 'fatigue', 'is_systemic' => true, 'is_active' => false]);

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['q' => 'fatigue']))
        ->assertOk();

    expect($response->json())->toBe([]);
});

it('returns an empty result rather than erroring when nothing matches', function () {
    $staff = staffUser(Role::NURSE);

    $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['q' => 'nonexistent-symptom-xyz']))
        ->assertOk()
        ->assertJson([]);
});

it('returns a region match that sorts after the result limit under alphabetically-earlier noise', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();
    $chest = BodyRegion::where('key', 'chest')->first();

    // 55 symptoms that sort alphabetically before "Zzz Region Match" and are
    // NOT applicable to Head — if region filtering ever happens after the
    // SQL LIMIT (instead of before it), these alone fill the limit and the
    // real match below is silently dropped.
    for ($i = 0; $i < 55; $i++) {
        $noise = Symptom::create([
            'name' => sprintf('Noise Symptom %03d', $i),
            'normalized_name' => sprintf('noise symptom %03d', $i),
        ]);
        $noise->bodyRegions()->attach($chest);
    }

    $match = Symptom::create(['name' => 'Zzz Region Match', 'normalized_name' => 'zzz region match']);
    $match->bodyRegions()->attach($head);

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['body_region_id' => $head->id]))
        ->assertOk();

    expect(collect($response->json())->pluck('name'))->toContain('Zzz Region Match');
});

it('includes a symptom assigned to multiple regions under each of them', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();
    $neck = BodyRegion::where('key', 'neck')->first();

    $symptom = Symptom::create(['name' => 'Stiffness', 'normalized_name' => 'stiffness']);
    $symptom->bodyRegions()->attach([$head->id, $neck->id]);

    foreach ([$head, $neck] as $region) {
        $response = $this->actingAs($staff)
            ->getJson(route('clinical.symptoms.index', ['body_region_id' => $region->id]))
            ->assertOk();

        expect(collect($response->json())->pluck('name'))->toContain('Stiffness');
    }
});

it('never returns a symptom more than once even when it is linked to several regions', function () {
    $staff = staffUser(Role::NURSE);
    $head = BodyRegion::where('key', 'head')->first();
    $neck = BodyRegion::where('key', 'neck')->first();
    $chest = BodyRegion::where('key', 'chest')->first();

    $symptom = Symptom::create(['name' => 'Multi Region Symptom', 'normalized_name' => 'multi region symptom']);
    $symptom->bodyRegions()->attach([$head->id, $neck->id, $chest->id]);

    $response = $this->actingAs($staff)
        ->getJson(route('clinical.symptoms.index', ['q' => 'multi region']))
        ->assertOk();

    expect($response->json())->toHaveCount(1);
});

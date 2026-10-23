<?php

use App\Models\BodyRegion;
use App\Models\Symptom;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function seedDimSymptom(string $name, ?string $displayName = null, ?string $normalizedName = null): void
{
    DB::table(T::table(T::DIM_SYMPTOM))->insert([
        'name' => $name,
        'display_name' => $displayName ?? $name,
        'normalized_name' => $normalizedName ?? mb_strtolower(trim(preg_replace('/\s+/', ' ', $displayName ?? $name))),
        'is_tracked' => true,
    ]);
}

it('imports distinct symptom names as inactive, unclassified entries', function () {
    seedDimSymptom('Headache');
    seedDimSymptom('Sore Throat');

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('2 symptom(s) imported')
        ->expectsOutputToContain('Headache')
        ->expectsOutputToContain('Sore Throat');

    expect(Symptom::count())->toBe(2);

    $headache = Symptom::where('normalized_name', 'headache')->first();
    expect($headache)->not->toBeNull();
    expect($headache->name)->toBe('Headache');
    expect($headache->is_active)->toBeFalse();
    expect($headache->is_systemic)->toBeFalse();
    expect($headache->bodyRegions)->toHaveCount(0);
});

it('skips empty or whitespace-only source names and reports them', function () {
    seedDimSymptom('Fever');
    DB::table(T::table(T::DIM_SYMPTOM))->insert([
        'name' => '   ',
        'display_name' => '   ',
        'normalized_name' => '',
        'is_tracked' => true,
    ]);

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('1 symptom(s) imported')
        ->expectsOutputToContain('skipped');

    expect(Symptom::count())->toBe(1);
    expect(Symptom::where('normalized_name', 'fever')->exists())->toBeTrue();
});

it('falls back to name when display_name is an empty string, not just null', function () {
    // Distinct from a null display_name (the usual legacy-row case): here
    // display_name is present but blank, which `??` alone does not treat
    // as "missing" — the fallback must still reach `name`.
    DB::table(T::table(T::DIM_SYMPTOM))->insert([
        'name' => 'Diarrhea',
        'display_name' => '',
        'normalized_name' => 'diarrhea',
        'is_tracked' => true,
    ]);

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('1 symptom(s) imported')
        ->expectsOutputToContain('Diarrhea');

    expect(Symptom::where('normalized_name', 'diarrhea')->exists())->toBeTrue();
});

it('falls back to name when display_name is whitespace-only', function () {
    DB::table(T::table(T::DIM_SYMPTOM))->insert([
        'name' => 'Vomiting',
        'display_name' => '   ',
        'normalized_name' => 'vomiting',
        'is_tracked' => true,
    ]);

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('1 symptom(s) imported')
        ->expectsOutputToContain('Vomiting');

    expect(Symptom::where('normalized_name', 'vomiting')->exists())->toBeTrue();
});

it('skips a row whose display_name and name are both blank', function () {
    DB::table(T::table(T::DIM_SYMPTOM))->insert([
        'name' => '   ',
        'display_name' => '',
        'normalized_name' => '',
        'is_tracked' => true,
    ]);

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('No new symptoms to import.')
        ->expectsOutputToContain('(empty)');

    expect(Symptom::count())->toBe(0);
});

it('is idempotent: rerunning creates no duplicates and reports existing entries', function () {
    seedDimSymptom('Fatigue');

    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);
    expect(Symptom::count())->toBe(1);

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('No new symptoms to import.')
        ->expectsOutputToContain('already in the catalog');

    expect(Symptom::count())->toBe(1);
});

it('never overwrites an administrator-reviewed symptom on rerun', function () {
    seedDimSymptom('Fatigue');
    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);

    $fatigue = Symptom::where('normalized_name', 'fatigue')->firstOrFail();
    $fatigue->update(['is_active' => true, 'is_systemic' => true]);

    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);

    $fatigue->refresh();
    expect($fatigue->is_active)->toBeTrue();
    expect($fatigue->is_systemic)->toBeTrue();
    expect(Symptom::count())->toBe(1);
});

it('never overwrites an administrator-assigned region on rerun', function () {
    seedDimSymptom('Headache');
    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);

    $headache = Symptom::where('normalized_name', 'headache')->firstOrFail();
    $head = BodyRegion::where('key', 'head')->first();
    $headache->bodyRegions()->attach($head);
    $headache->update(['is_active' => true]);

    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);

    $headache->refresh();
    expect($headache->is_active)->toBeTrue();
    expect($headache->bodyRegions->pluck('id')->all())->toBe([$head->id]);
});

it('matches an existing catalog entry by normalized name instead of duplicating it', function () {
    // Simulates a symptom already in the catalog (admin-added, or imported
    // earlier) whose raw casing/spacing differs from how the analytics
    // dimension happens to store the same name.
    Symptom::create(['name' => 'sore throat', 'normalized_name' => 'sore throat', 'is_active' => true]);

    seedDimSymptom('Sore  Throat');

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('No new symptoms to import.')
        ->expectsOutputToContain('already in the catalog');

    expect(Symptom::where('normalized_name', 'sore throat')->count())->toBe(1);
    // The pre-existing, admin-reviewed row is untouched, not replaced.
    expect(Symptom::where('normalized_name', 'sore throat')->first()->is_active)->toBeTrue();
});

it('does not touch historical consultation or analytics records', function () {
    seedDimSymptom('Cough');

    $dimCountBefore = DB::table(T::table(T::DIM_SYMPTOM))->count();
    $factCountBefore = DB::table(T::table(T::FACT_SYMPTOM))->count();

    $this->artisan('symptoms:import-from-analytics')->assertExitCode(0);

    expect(DB::table(T::table(T::DIM_SYMPTOM))->count())->toBe($dimCountBefore);
    expect(DB::table(T::table(T::FACT_SYMPTOM))->count())->toBe($factCountBefore);
});

it('fails safely with a clear message when the analytics dimension table is unavailable', function () {
    Schema::drop(T::table(T::DIM_SYMPTOM));

    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(1)
        ->expectsOutputToContain('does not exist');

    expect(Symptom::count())->toBe(0);
});

it('reports nothing to import when the analytics dimension is empty', function () {
    $this->artisan('symptoms:import-from-analytics')
        ->assertExitCode(0)
        ->expectsOutputToContain('No new symptoms to import.');

    expect(Symptom::count())->toBe(0);
});

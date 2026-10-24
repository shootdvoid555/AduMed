<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use App\Support\Analytics\AnalyticsTables as T;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function eligStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
        'college_id' => collegeId('College of Engineering'),
        'department' => 'Dept',
        'is_enrolled' => true,
        'is_active' => true,
    ]);
}

function eligVisit(int $studentNumber, int $daysAgo, array $symptoms): StudentAppointment
{
    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'appointment_date' => $daysAgo === 0 ? now()->startOfDay() : now()->subDays($daysAgo)->setTime(9, 0),
        'appointment_type' => 'General',
        'source' => 'walk_in',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => $symptoms]],
        'status' => 'completed',
    ]);
}

function eligSymptomRow(string $normalizedName): ?object
{
    return DB::table(T::table(T::DIM_SYMPTOM))->where('normalized_name', $normalizedName)->first();
}

it('discovers a new symptom as untracked and unreviewed', function () {
    eligStudent(1);
    eligVisit(1, 0, ['Minor Wound']);

    $row = eligSymptomRow('minor wound');

    expect($row)->not->toBeNull()
        ->and((bool) $row->is_tracked)->toBeFalse()
        ->and($row->reviewed_at)->toBeNull();
});

it('marks an unreviewed symptom eligible and persists reviewed_at and reviewed_by', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(2);
    eligVisit(2, 0, ['Fever']);
    $row = eligSymptomRow('fever');

    $response = $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => true])
        ->assertOk()
        ->assertJsonPath('status', 'eligible');

    $updated = eligSymptomRow('fever');
    expect((bool) $updated->is_tracked)->toBeTrue()
        ->and($updated->reviewed_at)->not->toBeNull()
        ->and((int) $updated->reviewed_by)->toBe($admin->id);
});

it('marks a symptom excluded and persists the decision', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(3);
    eligVisit(3, 0, ['Muscle Strain']);
    $row = eligSymptomRow('muscle strain');

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => false])
        ->assertOk()
        ->assertJsonPath('status', 'excluded');

    $updated = eligSymptomRow('muscle strain');
    expect((bool) $updated->is_tracked)->toBeFalse()
        ->and($updated->reviewed_at)->not->toBeNull();
});

it('eligible symptoms contribute to clusters and the epidemic curve, excluded ones do not', function () {
    $admin = staffUser(Role::SUPER_ADMIN);

    foreach (range(1, 6) as $i) {
        eligStudent($i);
        eligVisit($i, 0, ['Fever']);
    }
    eligStudent(10);
    eligVisit(10, 3, ['Fever']); // baseline case so the series isn't empty

    foreach (range(20, 25) as $i) {
        eligStudent($i);
        eligVisit($i, 0, ['Muscle Strain']);
    }

    $fever = eligSymptomRow('fever');
    $strain = eligSymptomRow('muscle strain');

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $fever->symptom_key), ['is_tracked' => true])
        ->assertOk();
    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $strain->symptom_key), ['is_tracked' => false])
        ->assertOk();

    app(AnalyticsRefreshService::class)->rebuild();

    $service = app(\App\Services\Analytics\AnalyticsQueryService::class);
    $filters = \App\Services\Analytics\AnalyticsFilters::fromRequest(\Illuminate\Http\Request::create('/', 'GET', ['days' => 7]));

    $clusters = $service->clusters($filters);

    expect($clusters->pluck('symptom')->all())->toContain('Fever')
        ->and($clusters->pluck('symptom')->all())->not->toContain('Muscle Strain');

    $curve = $service->epidemicCurve($filters);
    $curveNames = collect($curve['symptoms'])->pluck('name')->all();

    expect($curveNames)->toContain('Fever')->and($curveNames)->not->toContain('Muscle Strain');
});

it('survives an analytics rebuild', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(4);
    eligVisit(4, 0, ['Diarrhea']);
    $row = eligSymptomRow('diarrhea');

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => true])
        ->assertOk();

    app(AnalyticsRefreshService::class)->rebuild();

    $after = eligSymptomRow('diarrhea');
    expect((bool) $after->is_tracked)->toBeTrue()
        ->and($after->reviewed_at)->not->toBeNull();
});

it('denies eligibility management to staff without the system_settings permission', function () {
    $nurse = staffUser(Role::NURSE);
    eligStudent(5);
    eligVisit(5, 0, ['Cough']);
    $row = eligSymptomRow('cough');

    $this->actingAs($nurse)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => true])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->getJson(route('system.settings.outbreak-symptom-eligibility.index', ['all' => 1]))
        ->assertForbidden();

    $untouched = eligSymptomRow('cough');
    expect((bool) $untouched->is_tracked)->toBeFalse()
        ->and($untouched->reviewed_at)->toBeNull();
});

it('rejects an invalid update and leaves eligibility and review metadata unchanged', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(6);
    eligVisit(6, 0, ['Headache']);
    $row = eligSymptomRow('headache');

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => 'not-a-boolean'])
        ->assertStatus(422);

    $unchanged = eligSymptomRow('headache');
    expect((bool) $unchanged->is_tracked)->toBeFalse()
        ->and($unchanged->reviewed_at)->toBeNull();
});

it('returns 404 for a symptom key that does not exist, without creating or changing anything', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    $before = DB::table(T::table(T::DIM_SYMPTOM))->count();

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', 999999), ['is_tracked' => true])
        ->assertNotFound();

    expect(DB::table(T::table(T::DIM_SYMPTOM))->count())->toBe($before);
});

it('does not dump the full list by default and respects the needs-review-style all flag', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(7);
    eligVisit(7, 0, ['Nausea']);

    $this->actingAs($admin)
        ->getJson(route('system.settings.outbreak-symptom-eligibility.index'))
        ->assertOk()
        ->assertJson([]);

    $this->actingAs($admin)
        ->getJson(route('system.settings.outbreak-symptom-eligibility.index', ['all' => 1]))
        ->assertOk()
        ->assertJsonFragment(['name' => 'Nausea', 'status' => 'unreviewed']);
});

it('does not change the source consultation record or the visit-volume alert path', function () {
    $admin = staffUser(Role::SUPER_ADMIN);
    eligStudent(8);
    $visit = eligVisit(8, 0, ['Fever']);
    $row = eligSymptomRow('fever');

    $before = $visit->fresh()->consultation_symptoms;
    $attackRatesBefore = app(\App\Services\OutbreakAnalyticsService::class)->calculateAttackRates();

    $this->actingAs($admin)
        ->patchJson(route('system.settings.outbreak-symptom-eligibility.update', $row->symptom_key), ['is_tracked' => true])
        ->assertOk();

    $after = $visit->fresh()->consultation_symptoms;
    $attackRatesAfter = app(\App\Services\OutbreakAnalyticsService::class)->calculateAttackRates();

    expect($after)->toBe($before)
        ->and($attackRatesAfter->toArray())->toBe($attackRatesBefore->toArray());
});

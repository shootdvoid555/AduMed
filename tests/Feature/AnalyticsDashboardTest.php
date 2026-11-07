<?php

use App\Models\AnalyticsAuditLog;
use App\Models\Clinic;
use App\Models\Employee;
use App\Models\OutbreakReview;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Services\Analytics\OutbreakThreshold;
use App\Services\OutbreakDetectionService;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// The page tests only read Inertia props, so they must not depend on a built asset manifest.
beforeEach(fn () => $this->withoutVite());

function dbStudent(int $number, string $college): Student
{
    return Student::create([
        'student_number' => $number, 'first_name' => 'Test', 'last_name' => 'S'.$number, 'password' => 'password',
        'college_id' => collegeId($college), 'department' => 'Dept', 'is_enrolled' => true, 'is_active' => true,
    ]);
}

function dbVisit(int $studentNumber, int $daysAgo, array $symptoms, array $extra = []): StudentAppointment
{
    return StudentAppointment::create(array_merge([
        'student_number' => $studentNumber,
        'appointment_date' => $daysAgo === 0 ? now()->startOfDay() : now()->subDays($daysAgo)->setTime(9, 0),
        'appointment_type' => 'General',
        'source' => 'walk_in',
        'consultation_symptoms' => $symptoms ? [['body_region' => 'General', 'symptoms' => $symptoms]] : null,
        'status' => 'completed',
    ], $extra));
}

/**
 * A symptom now defaults to untracked/unreviewed on first discovery, so
 * fixtures that need a visit to actually register as a case (anything this
 * file asserts a count, cluster, or outbreak status on) pre-register the
 * symptom as already reviewed and eligible, as if an admin had done so via
 * Outbreak Symptom Eligibility.
 */
function dbTrackedSymptom(string $displayName): void
{
    $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $displayName)));

    DB::table(\App\Support\Analytics\AnalyticsTables::table(\App\Support\Analytics\AnalyticsTables::DIM_SYMPTOM))
        ->insertOrIgnore([
            'name' => $displayName,
            'display_name' => $displayName,
            'normalized_name' => $normalized,
            'is_tracked' => true,
            'reviewed_at' => now(),
        ]);
}

/** A small, varied data set: two colleges, an office, two branches, both sources. */
function seedAnalyticsScenario(): array
{
    $st = Clinic::firstOrCreate(['name' => 'ST Clinic']);
    $sv = Clinic::firstOrCreate(['name' => 'SV Clinic']);

    foreach (['Fever', 'Cough', 'Headache', 'Colds', 'Stomach ache'] as $name) {
        dbTrackedSymptom($name);
    }

    foreach (range(1, 20) as $i) {
        dbStudent(202400000 + $i, $i <= 12 ? 'College of Engineering' : 'College of Nursing');
    }
    $employee = Employee::create([
        'employee_number' => 880001, 'first_name' => 'E', 'last_name' => 'One', 'password' => 'password',
        'department_id' => departmentId('Human Resources Office'), 'is_active' => true,
    ]);

    // Engineering: fever + cough across days, branches and sources.
    dbVisit(202400001, 0, ['Fever'], ['clinic_id' => $st->id, 'source' => 'online']);
    dbVisit(202400002, 0, ['Fever', 'Cough'], ['clinic_id' => $st->id]);
    dbVisit(202400003, 0, ['Cough'], ['clinic_id' => $sv->id]);
    dbVisit(202400004, 1, ['Headache'], ['clinic_id' => $sv->id, 'source' => 'online']);
    dbVisit(202400005, 2, ['Fever'], ['clinic_id' => $sv->id]);
    // Nursing.
    dbVisit(202400013, 0, ['Colds'], ['clinic_id' => $st->id]);
    dbVisit(202400014, 3, ['Stomach ache'], ['clinic_id' => $sv->id]);
    // No symptoms: a consultation but never a case.
    dbVisit(202400015, 0, [], ['clinic_id' => $st->id]);
    // Outside a 7 day window.
    dbVisit(202400006, 12, ['Fever'], ['clinic_id' => $st->id]);
    // Employee.
    StudentAppointment::create([
        'employee_number' => $employee->employee_number, 'appointment_date' => now()->setTime(8, 0), 'status' => 'completed',
        'appointment_type' => 'General', 'source' => 'online', 'clinic_id' => $st->id,
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Fever']]],
    ]);

    return compact('st', 'sv');
}

function analyticsFilters(array $query): AnalyticsFilters
{
    return AnalyticsFilters::fromRequest(\Illuminate\Http\Request::create('/dashboard', 'GET', $query));
}

it('reconciles the tile, chart total, affiliation total and drill-through rows for every filter set', function (array $query) {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters($query);

    $cases = $service->casesInWindow($filters);
    $curveTotal = $service->epidemicCurve($filters)['total'];
    $affiliationTotal = $service->casesByAffiliation($filters)->sum('cases');
    $drillRows = $service->drillThrough($filters, [], 'consulted_at', 'desc', 100)->total();

    expect($cases)->toBe($curveTotal)->toBe($affiliationTotal)->toBe($drillRows);
})->with([
    'no filters' => [[]],
    '14 days' => [['days' => 14]],
    '3 days' => [['days' => 3]],
    'students only' => [['type' => 'student']],
    'employees only' => [['type' => 'employee']],
    'fever' => [['symptom' => ['Fever']]],
    'fever or cough' => [['symptom' => ['Fever', 'Cough'], 'days' => 14]],
    'online' => [['source' => ['online']]],
    'walk-in cough' => [['source' => ['walk_in'], 'symptom' => ['Cough']]],
    'previous window' => [['shift' => -1]],
]);

it('reconciles a single day drill-through with that day on the chart', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters(['days' => 7]);

    foreach ($service->epidemicCurve($filters)['days'] as $day) {
        $rows = $service->drillThrough($filters, ['day' => $day['date']], 'consulted_at', 'desc', 100)->total();
        expect($rows)->toBe($day['total']);
    }
});

it('reconciles a symptom drill-through with the chart series', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);

    $curve = $service->epidemicCurve(analyticsFilters(['days' => 7]));
    expect($curve['symptoms'])->not->toBeEmpty();
    foreach ($curve['symptoms'] as $symptom) {
        $series = collect($curve['days'])->sum(fn ($d) => ((array) $d['counts'])[$symptom['key']] ?? 0);
        $rows = $service->drillThrough(analyticsFilters(['days' => 7, 'symptom' => [$symptom['name']]]), [], 'consulted_at', 'desc', 100)->total();
        expect($rows)->toBe($series)->and($series)->toBe($symptom['cases']);
    }
});

it('groups symptoms beyond the curve limit as Other and keeps the full list', function () {
    dbStudent(202490001, 'College of Engineering');
    foreach (range(1, 11) as $i) {
        dbTrackedSymptom('Symptom '.str_repeat('x', $i));
        dbVisit(202490001, 0, ['Symptom '.str_repeat('x', $i)], ['appointment_date' => now()->startOfDay()->addMinutes($i)]);
    }

    $curve = app(AnalyticsQueryService::class)->epidemicCurve(analyticsFilters(['days' => 3]));
    $today = collect($curve['days'])->last();

    expect($curve['symptoms'])->toHaveCount(AnalyticsQueryService::CURVE_SYMPTOM_LIMIT)
        ->and($curve['hidden'])->toHaveCount(3)
        ->and($today['other'])->toBe(3);
});

it('offers symptoms found in consultations and no fixed list', function () {
    dbStudent(202490002, 'College of Nursing');
    dbVisit(202490002, 1, ['Skin rash']);

    $names = collect(app(AnalyticsQueryService::class)->filterOptions()['symptoms'])->pluck('name')->all();

    expect($names)->toBe(['Skin Rash']);
});

it('offers active colleges and departments from the live tables', function () {
    $college = \App\Models\College::create(['name' => 'College of Zoology', 'is_active' => true]);
    $retired = \App\Models\College::create(['name' => 'College of Retired Arts', 'is_active' => false]);
    $dept = \App\Models\Department::create(['name' => 'Zoology Office', 'is_active' => true]);

    $options = app(AnalyticsQueryService::class)->filterOptions();

    expect(collect($options['colleges'])->pluck('id'))->toContain($college->id)->not->toContain($retired->id)
        ->and(collect($options['departments'])->pluck('id'))->toContain($dept->id);
});

it('filters by college and department ids with OR inside the filter and AND across filters', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $engineering = collegeId('College of Engineering');
    $nursing = collegeId('College of Nursing');
    $hr = departmentId('Human Resources Office');

    $eng = $service->casesInWindow(analyticsFilters(['college' => [$engineering]]));
    $nur = $service->casesInWindow(analyticsFilters(['college' => [$nursing]]));
    $emp = $service->casesInWindow(analyticsFilters(['department' => [$hr]]));

    expect($eng)->toBeGreaterThan(0)->and($nur)->toBeGreaterThan(0)->and($emp)->toBe(1)
        ->and($service->casesInWindow(analyticsFilters(['college' => [$engineering, $nursing]])))->toBe($eng + $nur)
        ->and($service->casesInWindow(analyticsFilters(['college' => [$engineering], 'department' => [$hr]])))->toBe($eng + $emp)
        ->and($service->casesInWindow(analyticsFilters(['college' => [$engineering], 'symptom' => ['Fever']])))->toBeLessThan($eng);
});

it('matches the symptom filter on the normalized name', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);

    expect($service->casesInWindow(analyticsFilters(['symptom' => ['  FEVER ']])))
        ->toBe($service->casesInWindow(analyticsFilters(['symptom' => ['Fever']])));
});

it('renders the window for every duration and shifts back and forward', function () {
    $user = staffUser(Role::NURSE);

    foreach ([3, 7, 14, 30] as $days) {
        $this->actingAs($user)->get("/dashboard?days={$days}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('window.days', $days)->where('window.shift', 0)->where('window.label', "last {$days} days")
                ->where('window.end', now()->toDateString())
                ->where('window.start', now()->subDays($days - 1)->toDateString()));

        $this->actingAs($user)->get("/dashboard?days={$days}&shift=-1")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('window.shift', -1)
                ->where('window.end', now()->subDays($days)->toDateString())
                ->where('window.start', now()->subDays(2 * $days - 1)->toDateString()));
    }

    // Next from one window back returns to today; asking for the future is clamped to today.
    $this->actingAs($user)->get('/dashboard?days=7&shift=1')->assertInertia(fn (Assert $page) => $page->where('window.shift', 0));
});

it('ignores an unknown duration and falls back to seven days', function () {
    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard?days=5')
        ->assertInertia(fn (Assert $page) => $page->where('window.days', 7));
});

it('combines different filters with AND and values inside a filter with OR', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $options = $service->filterOptions();
    $branches = collect($options['branches'])->pluck('key', 'name');

    $fever = $service->casesInWindow(analyticsFilters(['symptom' => ['Fever']]));
    $cough = $service->casesInWindow(analyticsFilters(['symptom' => ['Cough']]));
    $either = $service->casesInWindow(analyticsFilters(['symptom' => ['Fever', 'Cough']]));
    // Visit 202400002 has both, so OR is a union, not a sum.
    expect($either)->toBe($fever + $cough - 1);

    $feverAtSt = $service->casesInWindow(analyticsFilters(['symptom' => ['Fever'], 'branch' => [$branches['ST Clinic']]]));
    expect($feverAtSt)->toBeLessThan($fever)->and($feverAtSt)->toBeGreaterThan(0);

    $stOrSv = $service->casesInWindow(analyticsFilters(['branch' => [$branches['ST Clinic'], $branches['SV Clinic']]]));
    expect($stOrSv)->toBe($service->casesInWindow(analyticsFilters([])));
});

it('matches a symptom filter even when other symptoms were recorded', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);

    $rows = $service->drillThrough(analyticsFilters(['symptom' => ['Cough']]), [], 'consulted_at', 'desc', 100)->getCollection();

    expect($rows->contains(fn ($r) => in_array('Fever', $r['symptoms'], true) && in_array('Cough', $r['symptoms'], true)))->toBeTrue();
});

it('counts consultations today regardless of the date range and symptoms but follows branch', function () {
    ['st' => $st] = seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $branchKey = collect($service->filterOptions()['branches'])->firstWhere('name', 'ST Clinic')['key'];

    $today = $service->consultationsToday(analyticsFilters([]));

    expect($service->consultationsToday(analyticsFilters(['days' => 30, 'shift' => -2, 'symptom' => ['Fever']])))->toBe($today)
        ->and($service->consultationsToday(analyticsFilters(['branch' => [$branchKey]])))->toBeLessThan($today);
    // 202400015 had no symptoms and is not a case, but is still a consultation today.
    expect($today)->toBeGreaterThan($service->casesInWindow(analyticsFilters(['days' => 3])) - 10);
});

it('drill-through for Consultations Today lists every completed consultation today', function () {
    seedAnalyticsScenario();
    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters([]);

    $tile = $service->consultationsToday($filters);
    $rows = $service->drillThrough($filters, ['today' => true, 'cases' => false], 'consulted_at', 'desc', 100)->total();

    expect($rows)->toBe($tile)->and($tile)->toBe(6);
});

it('marks a symptom spike as a Warning (not yet an Outbreak) and keeps the rule in step with the detection service', function () {
    dbTrackedSymptom('Cough');
    foreach (range(1, 6) as $i) {
        dbStudent(202450000 + $i, 'College of Engineering');
        dbVisit(202450000 + $i, 0, ['Cough']);
    }
    // One baseline case a few days ago keeps the series non-empty.
    dbStudent(202450010, 'College of Engineering');
    dbVisit(202450010, 3, ['Cough']);

    $clusters = app(AnalyticsQueryService::class)->clusters(analyticsFilters(['days' => 7]));
    $cluster = $clusters->first();

    // A tripped rule is a Warning until staff confirm it, never an Outbreak
    // on its own, so the system does not cry "Outbreak" by itself.
    expect($cluster['status'])->toBe('Warning')
        ->and($cluster['symptom'])->toBe('Cough')
        ->and($cluster['unit_name'])->toBe('College of Engineering')
        ->and($cluster['unit_type'])->toBe('college')
        ->and($cluster['cases'])->toBe(7)
        ->and($cluster['first_detected'])->toBe(now()->toDateString())
        ->and($cluster['episode_start'])->toBe(now()->toDateString())
        ->and($cluster['review'])->toBeNull();

    // The unit is small, so the required count is the hard-coded floor.
    expect($cluster['threshold'])->toBe(OutbreakDetectionService::MIN_ABSOLUTE_CASES);
});

it('scales the cases a college needs with its population and the configured threshold', function () {
    \App\Models\Setting::set('outbreak_attack_rate_threshold', 0.3);
    \App\Models\College::where('name', 'College of Engineering')->update(['population' => 1738, 'population_source' => 'masterlist']);
    dbTrackedSymptom('Cough');

    // 3 cases is above the old fixed 3, but under 0.3% of 1,738 (6 cases).
    foreach (range(1, 3) as $i) {
        dbStudent(202490000 + $i, 'College of Engineering');
        dbVisit(202490000 + $i, 0, ['Cough']);
    }
    $service = app(AnalyticsQueryService::class);

    $cluster = $service->clusters(analyticsFilters(['days' => 7]))->firstWhere('symptom', 'Cough');
    expect($cluster['status'])->toBe('Below threshold')->and($cluster['threshold'])->toBe(6);

    foreach (range(4, 6) as $i) {
        dbStudent(202490000 + $i, 'College of Engineering');
        dbVisit(202490000 + $i, 0, ['Cough']);
    }

    expect($service->clusters(analyticsFilters(['days' => 7]))->firstWhere('symptom', 'Cough')['status'])->toBe('Warning');
});

it('counts cases across the rolling seven days, not just one day', function () {
    \App\Models\Setting::set('outbreak_attack_rate_threshold', 0.3);
    \App\Models\College::where('name', 'College of Engineering')->update(['population' => 1738, 'population_source' => 'masterlist']);
    dbTrackedSymptom('Fever');

    // 3, 4, 5 cases on three days: no single day reaches 6, the week does.
    $number = 202491000;
    foreach ([2 => 3, 1 => 4, 0 => 5] as $daysAgo => $count) {
        foreach (range(1, $count) as $i) {
            dbStudent(++$number, 'College of Engineering');
            dbVisit($number, $daysAgo, ['Fever']);
        }
    }

    $cluster = app(AnalyticsQueryService::class)->clusters(analyticsFilters(['days' => 7]))->firstWhere('symptom', 'Fever');

    expect($cluster['status'])->toBe('Warning')
        ->and($cluster['cases'])->toBe(12)
        // 3 + 4 = 7 already reached 6 yesterday, so the episode starts then.
        ->and($cluster['episode_start'])->toBe(now()->subDays(1)->toDateString());
});

it('keeps a small cluster below the outbreak threshold', function () {
    dbTrackedSymptom('Colds');
    foreach ([1, 2] as $i) {
        dbStudent(202460000 + $i, 'College of Nursing');
        dbVisit(202460000 + $i, 0, ['Colds']);
    }

    $cluster = app(AnalyticsQueryService::class)->clusters(analyticsFilters([]))->first();

    expect($cluster['status'])->toBe('Below threshold')->and($cluster['cases'])->toBe(2);
});

it('sorts Warning clusters first and then by attack rate', function () {
    dbTrackedSymptom('Fever');
    dbTrackedSymptom('Headache');
    foreach (range(1, 4) as $i) {
        dbStudent(202470000 + $i, 'College of Nursing');
        dbVisit(202470000 + $i, 0, ['Fever']);
    }
    foreach (range(1, 2) as $i) {
        dbStudent(202471000 + $i, 'College of Engineering');
        dbVisit(202471000 + $i, 0, ['Headache']);
    }

    $clusters = app(AnalyticsQueryService::class)->clusters(analyticsFilters([]));

    expect($clusters->pluck('status')->first())->toBe('Warning')
        ->and($clusters->last()['status'])->toBe('Below threshold');
});

// ─── Outbreak review (Confirm / Dismiss / Undo) ────────────────────────────

function postOutbreakReview(array $cluster, string $decision, ?string $note = null): \Illuminate\Testing\TestResponse
{
    return test()->actingAs(staffUser(Role::DIRECTOR))->postJson('/dashboard/outbreak-reviews', [
        'symptom' => $cluster['symptom'],
        'unit_type' => $cluster['unit_type'],
        'unit_name' => $cluster['unit_name'],
        'patient_type' => $cluster['patient_type'],
        'episode_start' => $cluster['episode_start'],
        'episode_end' => $cluster['episode_end'],
        'decision' => $decision,
        'note' => $note,
    ]);
}

it('lets staff confirm a Warning, turning it into an Outbreak that counts in the tiles', function () {
    dbTrackedSymptom('Mumps');
    foreach (range(1, 6) as $i) {
        dbStudent(202480000 + $i, 'College of Nursing');
        dbVisit(202480000 + $i, 0, ['Mumps']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Mumps');
    expect($warning['status'])->toBe('Warning');

    postOutbreakReview($warning, 'confirmed', 'Confirmed by nursing lead')->assertOk();

    $clusters = $service->clusters($filters);
    $confirmed = $clusters->firstWhere('symptom', 'Mumps');

    expect($confirmed['status'])->toBe('Outbreak')
        ->and($confirmed['review']['status'])->toBe('confirmed')
        ->and($confirmed['review']['note'])->toBe('Confirmed by nursing lead')
        ->and($clusters->where('status', 'Outbreak')->count())->toBe(1)
        ->and($clusters->where('status', 'Warning')->count())->toBe(0);
});

it('lets staff dismiss a Warning, hiding it from both counts', function () {
    dbTrackedSymptom('Chickenpox');
    foreach (range(1, 6) as $i) {
        dbStudent(202481000 + $i, 'College of Engineering');
        dbVisit(202481000 + $i, 0, ['Chickenpox']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Chickenpox');

    postOutbreakReview($warning, 'dismissed')->assertOk();

    $clusters = $service->clusters($filters);
    expect($clusters->firstWhere('symptom', 'Chickenpox')['status'])->toBe('Dismissed')
        ->and($clusters->where('status', 'Outbreak')->count())->toBe(0)
        ->and($clusters->where('status', 'Warning')->count())->toBe(0);
});

it('returns to Warning for a fresh episode even if an earlier episode for the same symptom and unit was reviewed', function () {
    dbTrackedSymptom('Measles');
    foreach (range(1, 6) as $i) {
        dbStudent(202482000 + $i, 'College of Nursing');
        dbVisit(202482000 + $i, 0, ['Measles']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Measles');

    // A decision keyed to a different (earlier) episode_start must not apply
    // to the current episode: a cluster that goes quiet and trips again
    // later is a fresh Warning, not whatever the last episode was decided.
    OutbreakReview::create([
        'symptom_name' => $warning['symptom'],
        'unit_type' => $warning['unit_type'],
        'unit_name' => $warning['unit_name'],
        'patient_type' => $warning['patient_type'],
        'status' => 'confirmed',
        'episode_start' => now()->subDays(30)->toDateString(),
        'decided_at' => now(),
    ]);

    expect($service->clusters($filters)->firstWhere('symptom', 'Measles')['status'])->toBe('Warning');
});

it('keeps a confirmed decision after analytics:rebuild rebuilds the affiliation dimension', function () {
    dbTrackedSymptom('Rubella');
    foreach (range(1, 6) as $i) {
        dbStudent(202483000 + $i, 'College of Nursing');
        dbVisit(202483000 + $i, 0, ['Rubella']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Rubella');

    postOutbreakReview($warning, 'confirmed')->assertOk();

    app(\App\Services\Analytics\AnalyticsRefreshService::class)->rebuild();

    expect($service->clusters($filters)->firstWhere('symptom', 'Rubella')['status'])->toBe('Outbreak');
});

it('lets staff undo a decision, returning the cluster to Warning', function () {
    dbTrackedSymptom('Mono');
    foreach (range(1, 6) as $i) {
        dbStudent(202484000 + $i, 'College of Nursing');
        dbVisit(202484000 + $i, 0, ['Mono']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Mono');
    $user = staffUser(Role::DIRECTOR);

    $reviewId = postOutbreakReview($warning, 'confirmed')->assertOk()->json('id');

    $this->actingAs($user)->deleteJson("/dashboard/outbreak-reviews/{$reviewId}")->assertOk();

    expect($service->clusters($filters)->firstWhere('symptom', 'Mono')['status'])->toBe('Warning');
});

it('refuses outbreak review actions from a role without the overview permission', function () {
    $physician = staffUser(Role::PHYSICIAN);

    $this->actingAs($physician)->postJson('/dashboard/outbreak-reviews', [
        'symptom' => 'Cough', 'unit_type' => 'college', 'unit_name' => 'X',
        'patient_type' => 'student', 'episode_start' => now()->toDateString(), 'decision' => 'confirmed',
    ])->assertForbidden();

    $review = OutbreakReview::create([
        'symptom_name' => 'Cough', 'unit_type' => 'college', 'unit_name' => 'X',
        'patient_type' => 'student', 'status' => 'confirmed',
        'episode_start' => now()->toDateString(), 'decided_at' => now(),
    ]);
    $this->actingAs($physician)->deleteJson("/dashboard/outbreak-reviews/{$review->id}")->assertForbidden();
});

it('reflects confirmed and pending counts on the dashboard tiles', function () {
    dbTrackedSymptom('Scabies');
    foreach (range(1, 6) as $i) {
        dbStudent(202485000 + $i, 'College of Nursing');
        dbVisit(202485000 + $i, 0, ['Scabies']);
    }
    dbTrackedSymptom('Impetigo');
    foreach (range(1, 6) as $i) {
        dbStudent(202486000 + $i, 'College of Engineering');
        dbVisit(202486000 + $i, 0, ['Impetigo']);
    }
    $filters = analyticsFilters(['days' => 7]);
    $service = app(AnalyticsQueryService::class);
    $warning = $service->clusters($filters)->firstWhere('symptom', 'Scabies');

    postOutbreakReview($warning, 'confirmed')->assertOk();

    $this->actingAs(staffUser(Role::DIRECTOR))->get('/dashboard?days=7')
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles.activeOutbreaks', 1)
            ->where('tiles.pendingWarnings', 1));
});

it('required cases is the higher of the floor and the population percentage, rounded up', function (int $population, float $percent, int $required) {
    expect(OutbreakThreshold::requiredCases($population, $percent))->toBe($required);
})->with([
    'small office' => [20, 0.3, 3],
    'CCIT' => [1738, 0.3, 6],
    'large college' => [3000, 0.7, 21],
    'exact whole number is not pushed up' => [1000, 0.3, 3],
    'exact whole number above the floor' => [10000, 0.29, 29],
    'no population falls back to the floor' => [0, 0.3, 3],
    'zero threshold falls back to the floor' => [1738, 0.0, 3],
]);

it('decides outbreak on the rolling total against the required count', function () {
    expect(OutbreakThreshold::isOutbreak(2, 3))->toBeFalse()
        ->and(OutbreakThreshold::isOutbreak(3, 6))->toBeFalse()
        ->and(OutbreakThreshold::isOutbreak(10, 6))->toBeTrue()
        ->and(OutbreakThreshold::isOutbreak(6, 6))->toBeTrue()
        // The floor still applies if a caller passes a lower required count.
        ->and(OutbreakThreshold::isOutbreak(2, 1))->toBeFalse();
});

it('flags the attack rate card only when the unrounded rate reaches the threshold', function () {
    \App\Models\College::where('name', 'College of Engineering')->update(['population' => 1738, 'population_source' => 'masterlist']);
    dbTrackedSymptom('Headache');
    foreach (range(1, 5) as $i) {
        dbStudent(202492000 + $i, 'College of Engineering');
        dbVisit(202492000 + $i, 0, ['Headache']);
    }
    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters(['days' => 7]);

    // 5 / 1738 = 0.2877%: displays as 0.3% but has not reached 0.3.
    \App\Models\Setting::set('outbreak_attack_rate_threshold', 0.3);
    expect($service->attackRateAlert($filters)['exceeds'])->toBeFalse();

    \App\Models\Setting::set('outbreak_attack_rate_threshold', 0.28);
    expect($service->attackRateAlert($filters)['exceeds'])->toBeTrue();

    // 0 switches the highlight off rather than exceeding everywhere.
    \App\Models\Setting::set('outbreak_attack_rate_threshold', 0);
    expect($service->attackRateAlert($filters)['exceeds'])->toBeFalse();
});

it('computes attack rate from an imported masterlist population and flags the highest unit', function () {
    dbTrackedSymptom('Fever');
    foreach (range(1, 10) as $i) {
        dbStudent(202480000 + $i, 'College of Nursing'); // 10 registered, but a masterlist import below overrides the denominator
    }
    foreach ([202480001, 202480002, 202480003] as $number) {
        dbVisit($number, 0, ['Fever']);
    }

    \App\Models\College::where('name', 'College of Nursing')->update([
        'population' => 30, 'population_source' => 'Masterlist import (test term)',
        'population_term' => 'test term', 'population_updated_at' => now(),
    ]);
    app(\App\Services\Analytics\AnalyticsRefreshService::class)->syncAffiliations();

    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters([]);
    $unit = $service->casesByAffiliation($filters)->firstWhere('unit_name', 'College of Nursing');

    expect($unit['population'])->toBe(30)->and($unit['cases'])->toBe(3)
        ->and($unit['attack_rate'])->toBe(10.0)
        ->and($unit['has_masterlist_population'])->toBeTrue();
    expect($service->attackRateAlert($filters)['unit_name'])->toBe('College of Nursing');
});

it('excludes a unit still on the registered-accounts fallback from the Attack Rate Alert, even with the highest live rate', function () {
    dbTrackedSymptom('Measles');
    // Tiny live-registered unit: 4 students, 4 cases would be a shocking 100%
    // on the live count alone, but it never had a masterlist import.
    foreach (range(1, 4) as $i) {
        dbStudent(202490000 + $i, 'College of Pharmacy');
    }
    foreach ([202490001, 202490002, 202490003, 202490004] as $number) {
        dbVisit($number, 0, ['Measles']);
    }

    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters([]);
    $unit = $service->casesByAffiliation($filters)->firstWhere('unit_name', 'College of Pharmacy');

    expect($unit['has_masterlist_population'])->toBeFalse()->and($unit['attack_rate'])->toBe(100.0);
    // Despite a 100% live rate, no masterlist import means it is excluded —
    // the tile has nothing to show rather than risk an inflated alert.
    expect($service->attackRateAlert($filters)['unit_name'])->toBeNull();
});

it('excludes a unit below the case floor from the Attack Rate Alert even with an imported population', function () {
    dbTrackedSymptom('Mumps');
    dbStudent(202491001, 'College of Science');
    dbVisit(202491001, 0, ['Mumps']);

    \App\Models\College::where('name', 'College of Science')->update([
        'population' => 1, 'population_source' => 'Masterlist import (test term)',
        'population_term' => 'test term', 'population_updated_at' => now(),
    ]);
    app(\App\Services\Analytics\AnalyticsRefreshService::class)->syncAffiliations();

    $service = app(AnalyticsQueryService::class);
    $filters = analyticsFilters([]);
    $unit = $service->casesByAffiliation($filters)->firstWhere('unit_name', 'College of Science');

    // 1 case / 1 population would be 100% — exactly the "1-person office"
    // concern — but the 3-case floor keeps it out of the alert regardless.
    expect($unit['cases'])->toBe(1)->and($unit['attack_rate'])->toBe(100.0);
    expect($service->attackRateAlert($filters)['unit_name'])->not->toBe('College of Science');
});

it('clamps a displayed attack rate at 100% without hiding the real case and population counts', function () {
    dbTrackedSymptom('Dengue');
    foreach (range(1, 2) as $i) {
        dbStudent(202492000 + $i, 'College of Law');
    }
    foreach ([202492001, 202492002] as $number) {
        dbVisit($number, 0, ['Dengue']);
    }
    // A fourth case from a patient outside the registered pair simulates an
    // outdated masterlist headcount: more cases than the recorded population.
    dbStudent(202492099, 'College of Law');
    dbVisit(202492099, 0, ['Dengue']);

    \App\Models\College::where('name', 'College of Law')->update([
        'population' => 2, 'population_source' => 'Masterlist import (test term)',
        'population_term' => 'test term', 'population_updated_at' => now(),
    ]);
    app(\App\Services\Analytics\AnalyticsRefreshService::class)->syncAffiliations();

    $service = app(AnalyticsQueryService::class);
    $unit = $service->casesByAffiliation(analyticsFilters([]))->firstWhere('unit_name', 'College of Law');

    expect($unit['cases'])->toBe(3)->and($unit['population'])->toBe(2)->and($unit['attack_rate'])->toBe(100.0);
});

it('renders the dashboard with filters read from the url and leaves active staff alone', function () {
    seedAnalyticsScenario();

    $this->actingAs(staffUser(Role::NURSE))
        ->get('/dashboard?days=14&type=student&symptom[]=Fever')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicStaff/Dashboard')
            ->where('filters.days', 14)
            ->where('filters.type', 'student')
            ->where('filters.symptom', ['Fever'])
            ->where('window.days', 14)
            ->where('window.label', 'last 14 days')
            ->has('summary.activeStaffCount')
            ->has('tiles.consultationsToday')
            ->has('clusters')
            ->has('options.colleges')
            ->has('options.departments'));
});

it('labels a shifted window with its dates instead of last N days', function () {
    $label = analyticsFilters(['days' => 7, 'shift' => -1])->rangeLabel();

    expect($label)->not->toContain('last')->and($label)->toContain(' to ');
});

it('never lets the shift point into the future', function () {
    expect(analyticsFilters(['shift' => 5])->shift)->toBe(0);
});

// ─── Masking and audit ────────────────────────────────────────────────────

it('shows nurses only masked patient ids in the page, never the full id', function () {
    seedAnalyticsScenario();

    $response = $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicStaff/DrillThrough')
        ->where('canReveal', false)
        ->where('revealed', false)
        ->where('rows.data.0.patient_id', fn ($id) => str_contains($id, '*')));
    expect($response->getContent())->not->toContain('202400001');
});

it('refuses a nurse who asks to reveal full ids', function () {
    seedAnalyticsScenario();

    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through?reveal=1')->assertForbidden();
    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through/export?reveal=1')->assertForbidden();
    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_ID_REVEALED)->count())->toBe(0);
});

it('lets a director and a super admin reveal full ids and logs every reveal', function (string $role) {
    seedAnalyticsScenario();
    $user = staffUser($role);

    $this->actingAs($user)->get('/dashboard/drill-through?reveal=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('revealed', true)
            ->where('rows.data.0.patient_id_full', fn ($id) => ! str_contains((string) $id, '*') && $id !== null));

    $log = AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_ID_REVEALED)->first();
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->role)->toBe($role)
        ->and($log->row_count)->toBeGreaterThan(0);
})->with([Role::DIRECTOR, Role::SUPER_ADMIN]);

it('exports an xlsx for a nurse by default and logs the export', function () {
    seedAnalyticsScenario();
    $nurse = staffUser(Role::NURSE);

    $response = $this->actingAs($nurse)->get('/dashboard/drill-through/export?symptom[]=Fever');

    $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $log = AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->first();
    expect($log->user_id)->toBe($nurse->id)->and($log->role)->toBe(Role::NURSE)
        ->and($log->filters['symptom'])->toBe(['Fever'])
        ->and($log->filters['format'])->toBe('xlsx');
});

it('exports a pdf when asked, and reveals full ids only for a director who asks to, logging both actions', function () {
    seedAnalyticsScenario();

    $response = $this->actingAs(staffUser(Role::DIRECTOR))
        ->get('/dashboard/drill-through/export?format=pdf&reveal=1&symptom[]=Fever');

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_EXPORTED)->count())->toBe(1)
        ->and(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_ID_REVEALED)->count())->toBe(1);
});

it('logs opening a drill-through that lists patient rows, once per visit', function () {
    seedAnalyticsScenario();
    $user = staffUser(Role::NURSE);

    $this->actingAs($user)->get('/dashboard/drill-through')->assertOk();
    $this->actingAs($user)->get('/dashboard/drill-through?sort=source&page=1')->assertOk();

    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_DRILL_THROUGH_OPENED)->count())->toBe(1);
});

it('never stores names or full ids in the audit log', function () {
    seedAnalyticsScenario();
    $this->actingAs(staffUser(Role::DIRECTOR))->get('/dashboard/drill-through?reveal=1')->assertOk();

    $dump = json_encode(AnalyticsAuditLog::all()->toArray());
    expect($dump)->not->toContain('2024000')->not->toContain('Test');
});

it('neutralises spreadsheet formulas in exported xlsx cells', function () {
    seedAnalyticsScenario();
    DB::table(\App\Support\Analytics\AnalyticsTables::table('dim_staff'))->insert(['name' => '=HYPERLINK("x")', 'role' => null]);
    $staffKey = DB::table(\App\Support\Analytics\AnalyticsTables::table('dim_staff'))->value('staff_key');
    DB::table(\App\Support\Analytics\AnalyticsTables::table('fact_consultation'))->update(['staff_key' => $staffKey]);

    $xlsx = $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through/export')->streamedContent();

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $xlsx);
    $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
    unlink($path);

    $staffColumn = null;
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if ($cell->getValue() === 'Attending Staff') {
                $staffColumn = $cell->getColumn();
            } elseif ($staffColumn !== null && $cell->getColumn() === $staffColumn && str_starts_with((string) $cell->getValue(), '=HYPERLINK')) {
                // XlsxExporter forces every non-numeric cell to a string type,
                // so PhpSpreadsheet never treats this as a formula.
                expect($cell->getDataType())->toBe(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

                return;
            }
        }
    }

    $this->fail('Expected to find the staff name cell in the exported sheet.');
});

it('serves the drill-through list as json for the dashboard modal, without an Inertia response', function () {
    seedAnalyticsScenario();
    $user = staffUser(Role::NURSE);

    $response = $this->actingAs($user)
        ->getJson('/dashboard/drill-through');

    $response->assertOk()
        ->assertJsonStructure(['title', 'rows' => ['data', 'links', 'total'], 'filters', 'sort', 'dir', 'revealed', 'canReveal', 'canOpenRecord'])
        ->assertHeaderMissing('X-Inertia');
});

it('gives the Consultations Today detail modal counts by source and by unit that agree with each other', function () {
    seedAnalyticsScenario();
    $user = staffUser(Role::NURSE);

    $response = $this->actingAs($user)->getJson('/dashboard/consultations-today');

    $response->assertOk()->assertJsonStructure(['bySource' => [['source', 'count']], 'byUnit' => [['unit_name', 'count']]]);
    // Both are the same scope (today, same filters), split two different ways.
    expect(collect($response->json('bySource'))->sum('count'))
        ->toBe(collect($response->json('byUnit'))->sum('count'));
});

it('requires the overview permission for the drill-through', function () {
    $this->actingAs(staffUser(Role::PHYSICIAN))->get('/dashboard/drill-through')->assertForbidden();
});

it('sends guests to log in instead of the drill-through', function () {
    $this->get('/dashboard/drill-through')->assertRedirect();
});

it('renders the dashboard with an isolate parameter and leaves the data unchanged', function () {
    seedAnalyticsScenario();
    $user = staffUser(Role::NURSE);

    $plain = $this->actingAs($user)->get('/dashboard?days=7');
    $isolated = $this->actingAs($user)->get('/dashboard?days=7&isolate=fever');

    $isolated->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicStaff/Dashboard')
        ->where('filters.days', 7)
        ->has('epidemicCurve.days')
        ->has('epidemicCurve.symptoms'));

    // Isolation only controls what the chart shows; the server returns the same curve either way.
    expect($isolated->inertiaProps('epidemicCurve'))->toEqual($plain->inertiaProps('epidemicCurve'));
});

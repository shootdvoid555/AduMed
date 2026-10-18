<?php

use App\Console\Commands\AnalyticsSeedTestDataCommand as Seeder;
use App\Models\AnalyticsAuditLog;
use App\Models\Clinic;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Support\Analytics\AnalyticsTables as T;
use App\Support\Rbac\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Clinic::firstOrCreate(['name' => 'ST Clinic']);
    Clinic::firstOrCreate(['name' => 'SV Clinic']);
    Clinic::firstOrCreate(['name' => 'CS Clinic']);
});

function seedTestData(): void
{
    test()->artisan('analytics:seed-test-data', ['--confirm' => true])->assertSuccessful();
}

function seedFilters(array $query = []): AnalyticsFilters
{
    return AnalyticsFilters::fromRequest(Request::create('/', 'GET', $query));
}

function seededAppointments()
{
    return StudentAppointment::query()->where(function ($q) {
        $q->whereBetween('student_number', [Seeder::STUDENT_FIRST, Seeder::STUDENT_LAST])
            ->orWhereBetween('employee_number', [Seeder::EMPLOYEE_FIRST, Seeder::EMPLOYEE_LAST]);
    });
}

it('creates nothing without --confirm', function () {
    $this->artisan('analytics:seed-test-data')->assertFailed();

    expect(Student::count())->toBe(0)->and(StudentAppointment::count())->toBe(0);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('analytics:seed-test-data', ['--confirm' => true])->assertFailed();

    expect(Student::count())->toBe(0);
});

it('creates 50 patients on the reserved identifiers', function () {
    seedTestData();

    $students = Student::query()->get();
    $employees = Employee::query()->get();

    expect($students)->toHaveCount(35)->and($employees)->toHaveCount(15)
        ->and($students->min('student_number'))->toBe(Seeder::STUDENT_FIRST)
        ->and($students->max('student_number'))->toBeLessThanOrEqual(Seeder::STUDENT_LAST)
        ->and($employees->min('employee_number'))->toBe(Seeder::EMPLOYEE_FIRST)
        ->and($students->every(fn ($s) => str_starts_with($s->email, 'seed.student') && str_ends_with($s->email, '@seed.test')))->toBeTrue()
        ->and($students->every(fn ($s) => $s->first_name === 'Seed' && str_starts_with($s->last_name, 'Student ')))->toBeTrue()
        ->and($students->every(fn ($s) => $s->is_enrolled && $s->is_active && $s->college_id !== null))->toBeTrue()
        ->and($employees->every(fn ($e) => $e->is_active && $e->department_id !== null))->toBeTrue()
        ->and($students->where('is_athlete', true))->not->toBeEmpty();
});

it('covers many colleges and departments and keeps staff accounts out', function () {
    seedTestData();

    expect(Student::query()->distinct()->count('college_id'))->toBeGreaterThan(1)
        ->and(Employee::query()->distinct()->count('department_id'))->toBeGreaterThan(1)
        ->and(\App\Models\User::count())->toBe(0)
        ->and(\App\Models\ClinicStaff::count())->toBe(0);
});

it('encrypts symptoms, email and phone at rest and hashes the password', function () {
    seedTestData();

    $raw = DB::table('student_appointments')->whereNotNull('consultation_symptoms')->value('consultation_symptoms');
    $student = DB::table('students')->first();

    expect($raw)->not->toContain('Cough')->not->toContain('Fever')
        ->and($student->email)->not->toContain('@seed.test')
        ->and($student->phone)->not->toContain('0999000')
        ->and($student->password)->toStartWith('$2y$');
});

it('creates about 250 consultations that mostly complete and use only real statuses', function () {
    seedTestData();

    $all = seededAppointments()->get();
    $completed = $all->where('status', 'completed')->count();

    expect($all->count())->toBeBetween(235, 265)
        ->and($completed / $all->count())->toBeBetween(0.8, 0.95)
        ->and($all->pluck('status')->unique()->diff(array_column(\App\Enums\AppointmentStatus::cases(), 'value'))->all())->toBe([])
        ->and($all->pluck('source')->unique()->sort()->values()->all())->toBe(['online', 'walk_in'])
        ->and($all->pluck('clinic_id')->unique()->count())->toBeGreaterThan(1)
        ->and($all->every(fn ($a) => $a->appointment_type === 'General'))->toBeTrue()
        ->and($all->filter(fn ($a) => $a->appointment_date->greaterThan(now())))->toBeEmpty()
        ->and($all->min('appointment_date')->greaterThanOrEqualTo(now()->subDays(31)))->toBeTrue();
});

it('records vitals and follow-up visits linked to their parent', function () {
    seedTestData();

    $completed = seededAppointments()->where('status', 'completed')->get();
    $followUps = $completed->whereNotNull('parent_appointment_id');

    expect($completed->every(fn ($a) => isset($a->consultation_vitals['blood_pressure'], $a->consultation_vitals['temperature'])))->toBeTrue()
        ->and($followUps->count())->toBeGreaterThanOrEqual(3)
        ->and($followUps->every(fn ($a) => StudentAppointment::find($a->parent_appointment_id) !== null))->toBeTrue();

    foreach ($followUps as $followUp) {
        expect((bool) DB::table(T::table(T::FACT_CONSULTATION))->where('consultation_id', $followUp->id)->value('is_case'))->toBeFalse();
    }
});

it('counts a repeated symptom within seven days once', function () {
    seedTestData();

    // For each patient and symptom, every case must be at least 7 days after the previous one.
    $rows = DB::table(T::table(T::FACT_SYMPTOM).' as fs')
        ->join(T::table(T::FACT_CONSULTATION).' as f', 'f.consultation_id', '=', 'fs.consultation_id')
        ->where('fs.is_case', true)
        ->get(['f.patient_key', 'fs.symptom_key', 'f.consulted_at'])
        ->groupBy(fn ($r) => $r->patient_key.'|'.$r->symptom_key);

    foreach ($rows as $group) {
        $times = $group->pluck('consulted_at')->map(fn ($t) => \Carbon\Carbon::parse($t))->sort()->values();
        foreach ($times as $i => $time) {
            if ($i > 0) {
                expect($times[$i - 1]->diffInDays($time))->toBeGreaterThanOrEqual(7);
            }
        }
    }

    // And the seeder really made same-symptom visits within 7 days that were not cases.
    $dupes = DB::table(T::table(T::FACT_SYMPTOM).' as fs')->where('fs.is_case', false)->count();
    expect($dupes)->toBeGreaterThan(0);
});

it('adds new symptoms dynamically and never creates duplicates from casing or spacing', function () {
    seedTestData();

    $normalized = DB::table(T::table(T::DIM_SYMPTOM))->pluck('normalized_name')->all();
    $names = DB::table(T::table(T::DIM_SYMPTOM))->pluck('name')->all();

    expect($normalized)->toBe(array_values(array_unique($normalized)))
        ->and(array_intersect($normalized, ['sore throat', 'diarrhea', 'skin rash']))->not->toBeEmpty()
        ->and(array_filter($names, fn ($n) => $n !== trim(preg_replace('/\s+/', ' ', $n))))->toBe([])
        ->and(count(array_filter($normalized, fn ($n) => $n === 'cough')))->toBe(1);
});

it('has at least eight completed consultations today', function () {
    seedTestData();

    expect(app(AnalyticsQueryService::class)->consultationsToday(seedFilters()))->toBeGreaterThanOrEqual(8);
});

it('shows two outbreak clusters and one below threshold', function () {
    seedTestData();

    $clusters = app(AnalyticsQueryService::class)->clusters(seedFilters(['days' => 7]));
    $outbreaks = $clusters->where('status', 'Outbreak');

    expect($outbreaks->pluck('symptom')->all())->toContain('Cough', 'Fever')
        ->and($outbreaks->count())->toBe(2)
        ->and($clusters->firstWhere(fn ($c) => $c['symptom'] === 'Colds' && $c['cases'] === 2)['status'])->toBe('Below threshold')
        ->and($clusters->firstWhere('symptom', 'Cough')['cases'])->toBeGreaterThanOrEqual(5)
        ->and($clusters->firstWhere('symptom', 'Fever')['patient_type'])->toBe('employee');
});

it('keeps every baseline quiet so only the designed clusters reach outbreak', function () {
    seedTestData();

    foreach ([7, 14, 30] as $days) {
        $outbreaks = app(AnalyticsQueryService::class)->clusters(seedFilters(['days' => $days]))->where('status', 'Outbreak');
        expect($outbreaks->pluck('symptom')->unique()->sort()->values()->all())->toBe(['Cough', 'Fever']);
    }
});

it('reconciles every card and chart total with its drill-through list', function () {
    seedTestData();
    $service = app(AnalyticsQueryService::class);

    foreach ([[], ['days' => 14], ['type' => 'employee'], ['symptom' => ['Cough']], ['source' => ['online']]] as $query) {
        $f = seedFilters($query);
        $cases = $service->casesInWindow($f);

        expect($cases)->toBe($service->epidemicCurve($f)['total'])
            ->toBe($service->casesByAffiliation($f)->sum('cases'))
            ->toBe($service->drillThrough($f, [], 'consulted_at', 'desc', 100)->total());
    }

    $today = $service->consultationsToday(seedFilters());
    expect($service->drillThrough(seedFilters(), ['today' => true, 'cases' => false], 'consulted_at', 'desc', 100)->total())->toBe($today);
});

it('shows seeded ids masked to a nurse and in full only to a director', function () {
    seedTestData();

    $nurse = $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through');
    $nurse->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.data.0.patient_id', fn ($id) => str_contains($id, '*')));
    expect($nurse->getContent())->not->toContain('2099000001')->not->toContain('9900000001');

    $this->actingAs(staffUser(Role::NURSE))->get('/dashboard/drill-through?reveal=1')->assertForbidden();

    $this->actingAs(staffUser(Role::DIRECTOR))->get('/dashboard/drill-through?reveal=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data.0.patient_id_full', fn ($id) => preg_match('/^(2099|9900)\d+$/', (string) $id) === 1));
    expect(AnalyticsAuditLog::where('action', AnalyticsAuditLog::ACTION_ID_REVEALED)->count())->toBe(1);
});

it('refuses to seed twice', function () {
    seedTestData();

    $this->artisan('analytics:seed-test-data', ['--confirm' => true])->assertFailed();

    expect(Student::count())->toBe(35);
});

it('removes only the seeded data and leaves real records untouched', function () {
    $real = Student::create([
        'student_number' => 202312345, 'first_name' => 'Real', 'last_name' => 'Patient', 'password' => 'password',
        'college_id' => collegeId('College of Engineering'), 'department' => 'Dept', 'is_enrolled' => true, 'is_active' => true,
    ]);
    $realEmployee = Employee::create([
        'employee_number' => 123456, 'first_name' => 'Real', 'last_name' => 'Staffer', 'password' => 'password',
        'department_id' => departmentId('Registrar'), 'is_active' => true,
    ]);
    $realVisit = StudentAppointment::create([
        'student_number' => $real->student_number, 'appointment_date' => now()->startOfDay(), 'status' => 'completed',
        'appointment_type' => 'General', 'source' => 'walk_in',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Fever']]],
    ]);

    seedTestData();
    expect(Student::count())->toBe(36)->and(seededAppointments()->count())->toBeGreaterThan(200);

    $this->artisan('analytics:seed-test-data', ['--remove' => true])->assertFailed(); // needs --confirm
    expect(Student::count())->toBe(36);

    $this->artisan('analytics:seed-test-data', ['--remove' => true, '--confirm' => true])->assertSuccessful();

    expect(Student::pluck('student_number')->all())->toBe([$real->student_number])
        ->and(Employee::pluck('employee_number')->all())->toBe([$realEmployee->employee_number])
        ->and(StudentAppointment::pluck('id')->all())->toBe([$realVisit->id])
        ->and(DB::table(T::table(T::FACT_CONSULTATION))->pluck('consultation_id')->all())->toBe([$realVisit->id]);
});

it('leaves nothing behind when removing and can seed again afterwards', function () {
    seedTestData();
    $this->artisan('analytics:seed-test-data', ['--remove' => true, '--confirm' => true])->assertSuccessful();

    expect(Student::count())->toBe(0)->and(Employee::count())->toBe(0)->and(StudentAppointment::count())->toBe(0)
        ->and(DB::table(T::table(T::FACT_CONSULTATION))->count())->toBe(0);

    seedTestData();
    expect(Student::count())->toBe(35);
});

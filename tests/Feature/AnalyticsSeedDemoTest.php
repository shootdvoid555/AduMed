<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\AnalyticsQueryService;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Support\Facades\DB;

it('seeds demo data through the models with an outbreak cluster', function () {
    $this->artisan('analytics:seed-demo', ['--days' => 14])->assertSuccessful();

    $clusters = app(AnalyticsQueryService::class)->clusters(AnalyticsFilters::fromRequest(\Illuminate\Http\Request::create('/', 'GET', ['days' => 7])));

    expect(StudentAppointment::count())->toBeGreaterThan(40)
        ->and($clusters->where('status', 'Outbreak')->count())->toBeGreaterThanOrEqual(1);
});

it('encrypts seeded symptoms at rest exactly like real data', function () {
    $this->artisan('analytics:seed-demo', ['--days' => 3])->assertSuccessful();

    $raw = DB::table('student_appointments')->value('consultation_symptoms');

    expect($raw)->not->toContain('Cough')->and($raw)->not->toContain('Headache');
});

it('purges only the seeded demo data', function () {
    $real = Student::create([
        'student_number' => 202499999, 'first_name' => 'Real', 'last_name' => 'Patient', 'password' => 'password',
        'college_id' => collegeId('College of Engineering'), 'department' => 'Dept', 'is_enrolled' => true, 'is_active' => true,
    ]);
    $realVisit = StudentAppointment::create([
        'student_number' => $real->student_number, 'appointment_date' => now()->setTime(8, 0), 'status' => 'completed',
        'appointment_type' => 'General', 'source' => 'walk_in',
        'consultation_symptoms' => [['body_region' => 'General', 'symptoms' => ['Fever']]],
    ]);

    $this->artisan('analytics:seed-demo', ['--days' => 5])->assertSuccessful();
    $this->artisan('analytics:seed-demo', ['--purge' => true])->assertSuccessful();

    expect(StudentAppointment::pluck('id')->all())->toBe([$realVisit->id])
        ->and(Student::pluck('student_number')->all())->toBe([202499999])
        ->and(Employee::count())->toBe(0)
        ->and(DB::table(T::table(T::TEST_DATA_REGISTRY))->count())->toBe(0);
});

it('refuses to seed in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('analytics:seed-demo')->assertFailed();

    expect(StudentAppointment::count())->toBe(0);
});

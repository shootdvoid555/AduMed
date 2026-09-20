<?php

use App\Jobs\ProcessOutbreakAnalysisJob;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Services\OutbreakAnalyticsService;
use App\Support\Rbac\Role;
use Illuminate\Support\Facades\DB;

function makeStudent(int $number, string $college, string $department, bool $enrolled = true): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
        'college_id' => collegeId($college),
        'department' => $department,
        'is_enrolled' => $enrolled,
    ]);
}

/**
 * Represents an actual completed clinic visit — the only thing that should
 * count as a "case" for outbreak analytics.
 */
function makeCase(
    int $studentNumber,
    string $college,
    string $department,
    int $daysAgo,
    string $condition = 'Influenza-like illness'
): StudentAppointment {
    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'appointment_date' => now()->subDays($daysAgo),
        'chief_complaint' => $condition,
        'status' => 'completed',
    ]);
}

/**
 * A completed visit as the epidemic curve sees it — what matters is the symptoms
 * the nurse logged, keyed by body region, not the chief_complaint text.
 *
 * @param  array<string, array<int, string>>  $symptomsByRegion
 */
function makeSymptomCase(int $studentNumber, int $daysAgo, array $symptomsByRegion): StudentAppointment
{
    return StudentAppointment::create([
        'student_number' => $studentNumber,
        'appointment_date' => now()->subDays($daysAgo),
        'chief_complaint' => implode(', ', array_keys($symptomsByRegion)) ?: 'Follow-up Visit',
        'consultation_symptoms' => collect($symptomsByRegion)
            ->map(fn (array $symptoms, string $region) => [
                'body_region' => $region,
                'symptoms' => $symptoms,
            ])
            ->values()
            ->all() ?: null,
        'status' => 'completed',
    ]);
}

function makeAdmin(string $email, string $role): User
{
    $user = User::create([
        'name' => 'Admin '.$role,
        'email' => $email,
        'password' => 'password',
    ]);

    ClinicStaff::create([
        'user_id' => $user->id,
        'role' => $role,
        'is_active' => true,
    ]);

    return $user;
}

it('computes attack rate below the outbreak threshold', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    collect(range(1, 3))->each(
        fn ($i) => makeCase($i, 'College A', 'Department A', daysAgo: 2)
    );

    $rates = app(OutbreakAnalyticsService::class)->calculateAttackRates();

    $row = $rates->firstWhere('college', 'College A');

    expect($row['attack_rate'])->toBe(3.0)
        ->and($row['is_outbreak'])->toBeFalse();
});

it('flags an outbreak when the attack rate reaches 5%', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    collect(range(1, 5))->each(
        fn ($i) => makeCase($i, 'College A', 'Department A', daysAgo: 2)
    );

    $row = app(OutbreakAnalyticsService::class)
        ->calculateAttackRates()
        ->firstWhere('college', 'College A');

    expect($row['attack_rate'])->toBe(5.0)
        ->and($row['is_outbreak'])->toBeTrue();
});

it('only counts outbreak cases within the 7-day window', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    makeCase(1, 'College A', 'Department A', daysAgo: 7);
    makeCase(2, 'College A', 'Department A', daysAgo: 8);
    makeCase(3, 'College A', 'Department A', daysAgo: 14);

    $row = app(OutbreakAnalyticsService::class)
        ->calculateAttackRates()
        ->firstWhere('college', 'College A');

    expect($row['new_cases'])->toBe(1)
        ->and($row['attack_rate'])->toBe(1.0);
});

it('counts a student with repeat visits as a single case', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    collect(range(1, 4))->each(
        fn () => makeCase(1, 'College A', 'Department A', daysAgo: 2)
    );

    $row = app(OutbreakAnalyticsService::class)
        ->calculateAttackRates()
        ->firstWhere('college', 'College A');

    expect($row['new_cases'])->toBe(1)
        ->and($row['attack_rate'])->toBe(1.0);
});

it('handles an empty population without dividing by zero', function () {
    $service = app(OutbreakAnalyticsService::class);

    expect($service->calculateAttackRates())->toHaveCount(0);

    $result = $service->refreshOutbreakCache();

    expect($result['summary']['active_outbreaks'])->toBe(0)
        ->and($result['summary']['total_cases_7d'])->toBe(0);
});

it('notifies clinic admins once per newly crossed threshold and deduplicates repeats', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    collect(range(1, 10))->each(
        fn ($i) => makeCase($i, 'College A', 'Department A', daysAgo: 1)
    );

    makeAdmin('admin@clinic.com', Role::SUPER_ADMIN);
    makeAdmin('director@clinic.com', Role::DIRECTOR);
    makeAdmin('nurse@clinic.com', Role::NURSE);

    ProcessOutbreakAnalysisJob::dispatchSync();

    expect(DB::table('notifications')->count())->toBe(2);

    ProcessOutbreakAnalysisJob::dispatchSync();

    expect(DB::table('notifications')->count())->toBe(2);

    $payload = json_decode(DB::table('notifications')->first()->data, true);

    expect($payload['title'])->toBe('Outbreak threshold exceeded')
        ->and($payload['active_outbreaks'])->toBe(1)
        ->and($payload['outbreak_areas'][0]['college'])->toBe('College A');
});

it('builds the epidemic curve from logged symptoms, not body regions or visit types', function () {
    makeStudent(1, 'College A', 'Department A');

    makeSymptomCase(1, daysAgo: 1, symptomsByRegion: [
        'Head' => ['Headache'],
        'Chest' => ['Cough'],
    ]);

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend();

    expect($trend['conditions'])->toEqualCanonicalizing(['Headache', 'Cough'])
        ->and($trend['conditions'])->not->toContain('Head')
        ->and($trend['conditions'])->not->toContain('Chest');

    $day = collect($trend['series'])->firstWhere('date', now()->subDay()->toDateString());

    expect($day['counts']['Headache'])->toBe(1)
        ->and($day['counts']['Cough'])->toBe(1);
});

it('counts a symptom once per visit even when logged under several body regions', function () {
    makeStudent(1, 'College A', 'Department A');

    makeSymptomCase(1, daysAgo: 1, symptomsByRegion: [
        'Head' => ['Headache'],
        'Neck' => ['Headache'],
    ]);

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend();
    $day = collect($trend['series'])->firstWhere('date', now()->subDay()->toDateString());

    expect($trend['conditions'])->toBe(['Headache'])
        ->and($day['counts']['Headache'])->toBe(1);
});

it('collapses casing and whitespace variants of the same symptom into one series', function () {
    collect(range(1, 3))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    makeSymptomCase(1, daysAgo: 1, symptomsByRegion: ['Head' => ['Fever']]);
    makeSymptomCase(2, daysAgo: 1, symptomsByRegion: ['Head' => ['fever']]);
    makeSymptomCase(3, daysAgo: 1, symptomsByRegion: ['Head' => ['  sore   throat ']]);

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend();
    $day = collect($trend['series'])->firstWhere('date', now()->subDay()->toDateString());

    expect($trend['conditions'])->toEqualCanonicalizing(['Fever', 'Sore Throat'])
        ->and($day['counts']['Fever'])->toBe(2)
        ->and($day['counts']['Sore Throat'])->toBe(1);
});

it('excludes visits with no symptoms recorded from the curve', function () {
    collect(range(1, 2))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    makeSymptomCase(1, daysAgo: 1, symptomsByRegion: []);
    makeCase(2, 'College A', 'Department A', daysAgo: 1);

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend();

    expect($trend['conditions'])->toBe([]);

    $labels = collect($trend['series'])->flatMap(fn ($point) => array_keys($point['counts']))->unique();

    expect($labels)->not->toContain('Follow-up Visit')
        ->and($labels)->not->toContain('General Consultation')
        ->and($labels)->toBeEmpty();
});

it('breaks out the top symptoms and buckets the rest as Other', function () {
    collect(range(1, 6))->each(fn ($i) => makeStudent($i, 'College A', 'Department A'));

    // Six distinct symptoms, descending frequency, so the sixth falls out of the top 5.
    $symptoms = ['Fever', 'Cough', 'Headache', 'Sore Throat', 'Nausea', 'Dizziness'];

    foreach ($symptoms as $rank => $symptom) {
        collect(range(0, 5 - $rank))->each(
            fn ($i) => makeSymptomCase($rank + 1, daysAgo: 1, symptomsByRegion: ['Head' => [$symptom]])
        );
    }

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend();
    $day = collect($trend['series'])->firstWhere('date', now()->subDay()->toDateString());

    expect($trend['conditions'])->toBe(['Fever', 'Cough', 'Headache', 'Sore Throat', 'Nausea', 'Other'])
        ->and($day['counts']['Fever'])->toBe(6)
        ->and($day['counts']['Nausea'])->toBe(2)
        ->and($day['counts']['Other'])->toBe(1);
});

it('emits a point for every day in the window, including days with no cases', function () {
    makeStudent(1, 'College A', 'Department A');
    makeSymptomCase(1, daysAgo: 1, symptomsByRegion: ['Head' => ['Fever']]);

    $trend = app(OutbreakAnalyticsService::class)->getConditionTrend(days: 14);

    expect($trend['series'])->toHaveCount(14);

    $quietDay = collect($trend['series'])->firstWhere('date', now()->subDays(5)->toDateString());

    expect($quietDay['counts']['Fever'])->toBe(0);
});

<?php

use App\Jobs\ProcessOutbreakAnalysisJob;
use App\Models\ClinicStaff;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Support\Facades\DB;

function makeStudent(string $number, string $college, string $department, bool $enrolled = true): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
        'college' => $college,
        'department' => $department,
        'is_enrolled' => $enrolled,
    ]);
}

function makeCase(
    string $studentNumber,
    string $college,
    string $department,
    int $daysAgo,
    bool $outbreak = true,
    string $condition = 'Influenza-like illness'
): PatientMedicalInfo {
    return PatientMedicalInfo::create([
        'student_number' => $studentNumber,
        'medical_condition' => $condition,
        'symptoms' => 'benchmark',
        'onset_date' => now()->subDays($daysAgo)->toDateString(),
        'severity_level' => 'moderate',
        'is_outbreak_case' => $outbreak,
        'college' => $college,
        'department' => $department,
    ]);
}

function makeAdmin(string $email, string $position): User
{
    $user = User::create([
        'name' => 'Admin '.$position,
        'email' => $email,
        'password' => 'password',
    ]);

    ClinicStaff::create([
        'user_id' => $user->id,
        'position' => $position,
        'is_active' => true,
    ]);

    return $user;
}

it('computes attack rate below the outbreak threshold', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent('S'.$i, 'College A', 'Department A'));

    collect(range(1, 3))->each(
        fn ($i) => makeCase('S'.$i, 'College A', 'Department A', daysAgo: 2)
    );

    $rates = app(OutbreakAnalyticsService::class)->calculateAttackRates();

    $row = $rates->firstWhere('college', 'College A');

    expect($row['attack_rate'])->toBe(3.0)
        ->and($row['is_outbreak'])->toBeFalse();
});

it('flags an outbreak when the attack rate reaches 5%', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent('S'.$i, 'College A', 'Department A'));

    collect(range(1, 5))->each(
        fn ($i) => makeCase('S'.$i, 'College A', 'Department A', daysAgo: 2)
    );

    $row = app(OutbreakAnalyticsService::class)
        ->calculateAttackRates()
        ->firstWhere('college', 'College A');

    expect($row['attack_rate'])->toBe(5.0)
        ->and($row['is_outbreak'])->toBeTrue();
});

it('only counts outbreak cases within the 7-day window', function () {
    collect(range(1, 100))->each(fn ($i) => makeStudent('S'.$i, 'College A', 'Department A'));

    makeCase('S1', 'College A', 'Department A', daysAgo: 7);
    makeCase('S2', 'College A', 'Department A', daysAgo: 8);
    makeCase('S3', 'College A', 'Department A', daysAgo: 14);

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
    collect(range(1, 100))->each(fn ($i) => makeStudent('S'.$i, 'College A', 'Department A'));

    collect(range(1, 10))->each(
        fn ($i) => makeCase('S'.$i, 'College A', 'Department A', daysAgo: 1)
    );

    makeAdmin('admin@clinic.com', 'Administrator');
    makeAdmin('director@clinic.com', 'Director');
    makeAdmin('nurse@clinic.com', 'Nurse');

    ProcessOutbreakAnalysisJob::dispatchSync();

    expect(DB::table('notifications')->count())->toBe(2);

    ProcessOutbreakAnalysisJob::dispatchSync();

    expect(DB::table('notifications')->count())->toBe(2);

    $payload = json_decode(DB::table('notifications')->first()->data, true);

    expect($payload['title'])->toBe('Outbreak threshold exceeded')
        ->and($payload['active_outbreaks'])->toBe(1)
        ->and($payload['outbreak_areas'][0]['college'])->toBe('College A');
});

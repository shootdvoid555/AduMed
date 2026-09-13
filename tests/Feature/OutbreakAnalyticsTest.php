<?php

use App\Jobs\ProcessOutbreakAnalysisJob;
use App\Models\ClinicStaff;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Support\Facades\DB;

function makeStudent(int $number, string $college, string $department, bool $enrolled = true): Student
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

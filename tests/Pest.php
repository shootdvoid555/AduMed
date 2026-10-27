<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A staff user with a real RBAC role attached, for tests that just need "any
 * authenticated staff member with full access" rather than exercising a
 * specific role's restrictions. Defaults to director (every staff permission
 * except the super-admin API testing tools).
 */
/**
 * The id of a college by name. The canonical colleges are seeded by migration;
 * a name outside that list is created on the fly for tests that need one.
 */
function collegeId(string $name): int
{
    return \App\Models\College::firstOrCreate(['name' => $name])->id;
}

/**
 * The id of a department by name. The canonical departments are seeded by
 * migration; a name outside that list is created on the fly for tests that
 * need one.
 */
function departmentId(string $name): int
{
    return \App\Models\Department::firstOrCreate(['name' => $name])->id;
}

function staffUser(string $role = \App\Support\Rbac\Role::DIRECTOR): \App\Models\User
{
    $user = \App\Models\User::factory()->create();

    \App\Models\ClinicStaff::create([
        'user_id' => $user->id,
        'employee_id' => 'TEST-'.$user->id,
        'role' => $role,
        'is_active' => true,
    ]);

    return $user;
}

/**
 * Mark a slot open on the clinic calendar and return the moment it sits at.
 *
 * Staff may only offer slots the clinic has actually opened, so any test that
 * reschedules has to open one first.
 */
function openSlotAt(\Illuminate\Support\Carbon $at): \Illuminate\Support\Carbon
{
    // whereDate, not firstOrNew(['date' => ...]): SQLite stores the cast date
    // as 'Y-m-d 00:00:00', so an exact match would miss the day's existing
    // row and open each slot on a duplicate row instead.
    $availability = \App\Models\ClinicAvailability::query()
        ->whereNull('clinic_branch')
        ->whereDate('date', $at->toDateString())
        ->first() ?? new \App\Models\ClinicAvailability(['date' => $at->toDateString()]);

    $slots = is_array($availability->slots) ? $availability->slots : [];
    $slots[$at->format('H:i')] = true;

    $availability->fill([
        'is_open' => true,
        'slots' => $slots,
    ])->save();

    return $at;
}

/**
 * A patient-bookable moment, opened on the clinic calendar: the weekday
 * $weekdaysAhead weekdays after $from (default now) at $time, which must be
 * one of config('clinic.slots'). Booking rejects anything else.
 */
function bookableSlot(int $weekdaysAhead = 2, string $time = '09:00', ?\Carbon\CarbonInterface $from = null): \Illuminate\Support\Carbon
{
    [$hour, $minute] = explode(':', $time);

    return openSlotAt(\Illuminate\Support\Carbon::instance($from ?? \Illuminate\Support\Carbon::now())
        ->addWeekdays($weekdaysAhead)
        ->setTime((int) $hour, (int) $minute));
}

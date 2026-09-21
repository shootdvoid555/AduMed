<?php

use App\Jobs\NotifySlotClosureCancellationsJob;
use App\Models\ClinicAvailability;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Notifications\AppointmentStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

function closureStudent(int $number): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Closure',
        'last_name' => 'Student',
        'email' => "closure{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

/**
 * Open the given slots on a date.
 *
 * The raw rewrite at the end is a SQLite accommodation, not part of the
 * behaviour under test: ClinicAvailability casts `date`, which round-trips
 * through the connection's datetime format, so SQLite stores
 * "2026-09-18 00:00:00" where production's Postgres `date` column holds
 * "2026-09-18". The controller looks rows up by "Y-m-d", so without this the
 * availability would be invisible to the code under test on SQLite alone.
 *
 * @param  array<int, string>  $slots
 */
function openSlots(string $date, array $slots): void
{
    ClinicAvailability::query()->create([
        'date' => $date,
        'is_open' => true,
        'clinic_branch' => 'ST Clinic',
        'slots' => array_fill_keys($slots, true),
    ]);

    DB::table('clinic_availabilities')
        ->where('date', $date.' 00:00:00')
        ->update(['date' => $date]);
}

/**
 * Open the 09:00 slot on $count consecutive days and book each one.
 *
 * One appointment per day rather than several on one day: scheduled_at carries
 * a unique index, so a slot holds a single booking. The real bulk case is a
 * clinic closing the same slot across a whole week.
 *
 * @return array{0: array<int, string>, 1: array<int, int>}
 */
function seedOpenSlotsWithBookings(int $count): array
{
    $dates = [];
    $ids = [];

    for ($i = 0; $i < $count; $i++) {
        $date = now()->addDays(5 + $i)->toDateString();
        $dates[] = $date;

        openSlots($date, ['09:00', '11:00']);

        $student = closureStudent(202600300 + $i);

        $ids[] = StudentAppointment::query()->create([
            'student_number' => $student->student_number,
            'full_name' => $student->name,
            'id_number' => (string) $student->student_number,
            'scheduled_at' => $date.' 09:00:00',
            'appointment_type' => 'General',
            'clinic_branch' => 'ST Clinic',
            'status' => 'pending',
        ])->id;
    }

    return [$dates, $ids];
}

/**
 * @param  array<int, string>  $dates
 */
function closeNineAmSlot(array $dates, ?string $remark = null): TestResponse
{
    return test()->actingAs(staffUser())->postJson('/clinic/availabilities/bulk?branch='.urlencode('ST Clinic'), array_filter([
        'updates' => array_map(fn (string $date): array => [
            'date' => $date,
            'is_open' => true,
            // 09:00 dropped — that is the closure.
            'slots' => ['11:00'],
        ], $dates),
        'remark' => $remark,
    ]));
}

it('dispatches exactly one job for a slot closure, whatever the booking count', function () {
    Queue::fake();

    [$dates] = seedOpenSlotsWithBookings(5);

    closeNineAmSlot($dates, 'The clinic is closed that week.')->assertOk();

    Queue::assertPushed(NotifySlotClosureCancellationsJob::class, 1);
});

it('passes plain ids rather than loading the appointment rows', function () {
    Queue::fake();

    [$dates, $ids] = seedOpenSlotsWithBookings(3);

    closeNineAmSlot($dates, 'Closed.')->assertOk();

    Queue::assertPushed(
        NotifySlotClosureCancellationsJob::class,
        fn (NotifySlotClosureCancellationsJob $job): bool => $job->appointmentIds === $ids
            && $job->remark === 'Closed.',
    );
});

it('dispatches no job when the closed slot had no bookings', function () {
    Queue::fake();

    $date = now()->addDays(5)->toDateString();

    openSlots($date, ['09:00', '11:00']);

    closeNineAmSlot([$date], 'Closed.')->assertOk();

    Queue::assertNotPushed(NotifySlotClosureCancellationsJob::class);
});

it('still cancels the appointments it notifies about', function () {
    Queue::fake();

    [$dates, $ids] = seedOpenSlotsWithBookings(2);

    closeNineAmSlot($dates)->assertOk();

    expect(StudentAppointment::query()->whereIn('id', $ids)->where('status', 'rejected')->count())->toBe(2);
});

it('notifies every affected patient on every channel they have', function () {
    Notification::fake();

    [, $ids] = seedOpenSlotsWithBookings(3);

    (new NotifySlotClosureCancellationsJob($ids, 'The clinic is closed.'))->handle();

    Notification::assertCount(3);

    Notification::assertSentTo(
        Student::query()->findOrFail(202600300),
        AppointmentStatusChangedNotification::class,
        // Email was once excluded here to protect Resend's 100-a-day free tier.
        // That left in-app as the only delivery whenever SMS was unavailable,
        // for the most disruptive message the clinic sends.
        fn ($notification, array $channels): bool => $channels === ['database', 'mail', 'sms'],
    );
});

it('honours a patient who opted out of clinic email', function () {
    Notification::fake();

    [, $ids] = seedOpenSlotsWithBookings(1);
    Student::query()->findOrFail(202600300)->update(['email_opt_out' => true]);

    (new NotifySlotClosureCancellationsJob($ids, 'The clinic is closed.'))->handle();

    Notification::assertSentTo(
        Student::query()->findOrFail(202600300),
        AppointmentStatusChangedNotification::class,
        fn ($notification, array $channels): bool => $channels === ['database', 'sms'],
    );
});

it('loads the patients in bulk rather than one query per appointment', function () {
    Notification::fake();

    [, $ids] = seedOpenSlotsWithBookings(6);

    DB::enableQueryLog();
    (new NotifySlotClosureCancellationsJob($ids, 'Closed.'))->handle();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // One chunk + its two eager loads, not 6 appointments x N lookups.
    expect($queries)->toBeLessThan(8);
});

<?php

use App\Models\ClinicAvailability;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Server-side booking rules: the appointment's identity comes from the
 * signed-in patient, only slots the clinic opened can be booked, and the
 * booking endpoint is rate limited per patient.
 */
function bookingStudent(int $number = 202608001): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Real',
        'last_name' => 'Student',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function bookingEmployee(int $number = 2026080001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Real',
        'last_name' => 'Employee',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
        'must_change_password' => false,
    ]);
}

function bookingPayload(Carbon $at, array $overrides = []): array
{
    return [
        'full_name' => 'Real Patient',
        'id_number' => '202608001',
        'scheduled_at' => $at->format('Y-m-d H:i:s'),
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'reason' => 'Check-up',
        ...$overrides,
    ];
}

it('stores the signed-in patient\'s identity, not the submitted one', function (string $guard) {
    $patient = $guard === 'student' ? bookingStudent() : bookingEmployee();

    $this->actingAs($patient, $guard)
        ->post("/{$guard}/appointments", bookingPayload(bookableSlot(), [
            'full_name' => 'Jane Dela Cruz',
            'id_number' => '202600123',
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route("{$guard}.appointments.index", absolute: false));

    $appointment = StudentAppointment::query()->sole();

    expect($appointment->full_name)->toBe($patient->name)
        ->and((string) $appointment->id_number)->toBe((string) $patient->getKey())
        ->and((string) $appointment->{"{$guard}_number"})->toBe((string) $patient->getKey());
})->with(['student', 'employee']);

it('books an open slot at the branch the clinic opened it for', function () {
    $at = bookableSlot(3, '13:00');
    ClinicAvailability::query()->create([
        'date' => $at->toDateString(), 'clinic_branch' => 'SV Clinic', 'is_open' => true, 'slots' => ['15:00' => true],
    ]);

    $this->actingAs(bookingStudent(), 'student')
        ->post('/student/appointments', bookingPayload($at->copy()->setTime(15, 0), ['clinic_branch' => 'SV Clinic']))
        ->assertSessionHasNoErrors();

    expect(StudentAppointment::query()->count())->toBe(1);
});

it('rejects a slot the clinic has not opened', function (Carbon $at) {
    $this->actingAs(bookingStudent(), 'student')
        ->post('/student/appointments', bookingPayload($at))
        ->assertInvalid(['scheduled_at' => 'not open for booking']);

    expect(StudentAppointment::query()->count())->toBe(0);
})->with([
    'off-slot time on an open day' => fn () => bookableSlot(2, '09:00')->setTime(10, 0),
    'slot time with seconds' => fn () => bookableSlot(2, '09:00')->setTime(9, 0, 30),
    'open day, that time not opened' => fn () => bookableSlot(2, '09:00')->setTime(11, 0),
    'day never opened' => fn () => Carbon::now()->addWeekdays(4)->setTime(9, 0),
    'weekend, even if opened' => fn () => openSlotAt(Carbon::now()->next(Carbon::SATURDAY)->setTime(9, 0)),
    'day marked closed' => fn () => tap(bookableSlot(), fn ($at) => ClinicAvailability::query()
        ->whereDate('date', $at->toDateString())->update(['is_open' => false])),
    'opened for another branch only' => fn () => tap(Carbon::now()->addWeekdays(2)->setTime(9, 0), fn ($at) => ClinicAvailability::query()->create([
        'date' => $at->toDateString(), 'clinic_branch' => 'SV Clinic', 'is_open' => true, 'slots' => ['09:00' => true],
    ])),
    'branch closed the day a global entry opened' => fn () => tap(bookableSlot(), fn ($at) => ClinicAvailability::query()->create([
        'date' => $at->toDateString(), 'clinic_branch' => 'ST Clinic', 'is_open' => false, 'slots' => null,
    ])),
]);

it('rejects a malformed time without creating anything', function () {
    $this->actingAs(bookingStudent(), 'student')
        ->post('/student/appointments', bookingPayload(bookableSlot(), ['scheduled_at' => 'next tuesday-ish']))
        ->assertInvalid(['scheduled_at']);

    expect(StudentAppointment::query()->count())->toBe(0);
});

it('still refuses a slot another patient already booked', function () {
    $at = bookableSlot();

    $this->actingAs(bookingStudent(), 'student')
        ->post('/student/appointments', bookingPayload($at))
        ->assertSessionHasNoErrors();

    $this->actingAs(bookingStudent(202608002), 'student')
        ->post('/student/appointments', bookingPayload($at))
        ->assertInvalid(['scheduled_at' => 'already booked']);

    expect(StudentAppointment::query()->count())->toBe(1);
});

it('rate limits booking per patient, whatever IP they use', function () {
    $student = bookingStudent();
    $rejected = bookingPayload(Carbon::now()->addWeekdays(2)->setTime(10, 0));

    foreach (range(1, 6) as $i) {
        $this->actingAs($student, 'student')
            ->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
            ->post('/student/appointments', $rejected)
            ->assertSessionHasErrors('scheduled_at');
    }

    $this->actingAs($student, 'student')
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
        ->post('/student/appointments', bookingPayload(bookableSlot()))
        ->assertStatus(429);

    expect(StudentAppointment::query()->count())->toBe(0);

    // Another patient keeps their own allowance.
    $this->actingAs(bookingStudent(202608002), 'student')
        ->post('/student/appointments', bookingPayload(bookableSlot()))
        ->assertSessionHasNoErrors();
});

it('accepts a booking on the last day of the horizon and rejects the day after', function () {
    // From a Monday, today + 56 days is also a Monday, so the boundary is a weekday.
    $this->travelTo(Carbon::parse('next monday 08:00'));
    $lastDay = openSlotAt(Carbon::today()->addDays(config('clinic.booking_horizon_days'))->setTime(9, 0));
    $dayAfter = openSlotAt($lastDay->copy()->addDay());

    $this->actingAs(bookingStudent(), 'student')
        ->post('/student/appointments', bookingPayload($dayAfter))
        ->assertInvalid(['scheduled_at' => 'at most 56 days ahead']);

    expect(StudentAppointment::query()->count())->toBe(0);

    $this->actingAs(bookingStudent(202608002), 'student')
        ->post('/student/appointments', bookingPayload($lastDay))
        ->assertSessionHasNoErrors();

    expect(StudentAppointment::query()->count())->toBe(1);
});

it('allows two pending General appointments and rejects a third', function (string $guard) {
    $patient = $guard === 'student' ? bookingStudent() : bookingEmployee();

    foreach (['09:00', '11:00'] as $time) {
        $this->actingAs($patient, $guard)
            ->post("/{$guard}/appointments", bookingPayload(bookableSlot(2, $time)))
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($patient, $guard)
        ->post("/{$guard}/appointments", bookingPayload(bookableSlot(2, '13:00')))
        ->assertInvalid(['appointment_type' => 'pending General appointments']);

    expect($patient->appointments()->count())->toBe(2);
})->with(['student', 'employee']);

it('counts only the patient\'s own pending General appointments', function () {
    $student = bookingStudent();
    $other = bookingStudent(202608002);

    $existing = fn ($patient, string $type, string $status, int $weekdays) => StudentAppointment::query()->create([
        'student_number' => $patient->student_number,
        'full_name' => $patient->name,
        'id_number' => $patient->student_number,
        'scheduled_at' => Carbon::now()->addWeekdays($weekdays)->setTime(15, 0),
        'appointment_type' => $type,
        'clinic_branch' => 'SV Clinic',
        'status' => $status,
    ]);

    // None of these count: not pending, or not General, or not this patient.
    foreach (['approved', 'rejected', 'cancelled', 'completed'] as $i => $status) {
        $existing($student, 'General', $status, 10 + $i);
    }
    $existing($student, 'Cleaning', 'pending', 15);
    $existing($other, 'General', 'pending', 16);
    $existing($other, 'General', 'pending', 17);

    foreach (['09:00', '11:00'] as $time) {
        $this->actingAs($student, 'student')
            ->post('/student/appointments', bookingPayload(bookableSlot(2, $time)))
            ->assertSessionHasNoErrors();
    }

    expect($student->appointments()->where('status', 'pending')->where('appointment_type', 'General')->count())->toBe(2);
});

it('agrees with the availability API on which slots are open', function (array $rows, bool $open) {
    $at = Carbon::now()->addWeekdays(3)->setTime(9, 0);

    foreach ($rows as $row) {
        ClinicAvailability::query()->create(['date' => $at->toDateString(), ...$row]);
    }

    $student = bookingStudent();
    $day = collect($this->actingAs($student, 'student')
        ->getJson('/clinic/availabilities?'.http_build_query([
            'branch' => 'ST Clinic', 'start' => $at->toDateString(), 'end' => $at->copy()->addDay()->toDateString(),
        ]))
        ->assertOk()
        ->json())->firstWhere('date', $at->toDateString());

    expect($day['is_open'] && $day['slots']['09:00']['open'])->toBe($open);

    $response = $this->actingAs($student, 'student')->post('/student/appointments', bookingPayload($at));

    $open ? $response->assertSessionHasNoErrors() : $response->assertInvalid(['scheduled_at' => 'not open for booking']);
})->with([
    'global open only' => [[['clinic_branch' => null, 'is_open' => true, 'slots' => ['09:00' => true]]], true],
    'branch open only' => [[['clinic_branch' => 'ST Clinic', 'is_open' => true, 'slots' => ['09:00' => true]]], true],
    'branch closes a globally open day' => [[
        ['clinic_branch' => 'ST Clinic', 'is_open' => false, 'slots' => null],
        ['clinic_branch' => null, 'is_open' => true, 'slots' => ['09:00' => true]],
    ], false],
    'branch opens a globally closed day' => [[
        ['clinic_branch' => 'ST Clinic', 'is_open' => true, 'slots' => ['09:00' => true]],
        ['clinic_branch' => null, 'is_open' => false, 'slots' => null],
    ], true],
    'branch row without that time' => [[
        ['clinic_branch' => null, 'is_open' => true, 'slots' => ['09:00' => true]],
        ['clinic_branch' => 'ST Clinic', 'is_open' => true, 'slots' => ['11:00' => true]],
    ], false],
    'another branch open only' => [[['clinic_branch' => 'SV Clinic', 'is_open' => true, 'slots' => ['09:00' => true]]], false],
]);

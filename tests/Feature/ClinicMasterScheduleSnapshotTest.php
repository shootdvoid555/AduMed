<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Support\ClinicScheduleSnapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(fn () => Carbon::setTestNow());

function snapAppointment(string $status, string $scheduledAt, array $extra = [], bool $exact = false): StudentAppointment
{
    static $n = 202609000;
    $n++;

    if (! isset($extra['student_number'])) {
        Student::query()->create([
            'student_number' => $n,
            'first_name' => 'Snap',
            'last_name' => "Student{$n}",
            'email' => "snap{$n}@example.com",
            'password' => Hash::make('password'),
            'birthdate' => '2000-01-01',
        ]);
    }

    return StudentAppointment::query()->create(array_merge([
        'student_number' => $n,
        'full_name' => "Patient {$n}",
        'id_number' => (string) $n,
        // Active slots are unique on scheduled_at, so stagger by a few seconds
        // to let one test hold several appointments on the same nominal slot.
        'scheduled_at' => Carbon::parse($scheduledAt)->addSeconds($exact ? 0 : $n % 1000)->toDateTimeString(),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => $status,
    ], $extra));
}

/** Set updated_at without Eloquent overwriting it. */
function touchedAt(StudentAppointment $appointment, string $when): StudentAppointment
{
    StudentAppointment::query()->whereKey($appointment->id)->toBase()->update(['updated_at' => $when]);

    return $appointment->refresh();
}

function snap(?string $branch = 'ST Clinic'): array
{
    return ClinicScheduleSnapshot::build($branch);
}

// ---- Upcoming: Monday to Friday only ---------------------------------------

it('counts upcoming from today through this Friday and no further', function () {
    Carbon::setTestNow('2026-11-04 08:00:00'); // Wednesday

    snapAppointment('approved', '2026-11-03 09:00:00'); // yesterday
    snapAppointment('approved', '2026-11-04 09:00:00'); // today
    snapAppointment('pending', '2026-11-06 16:00:00'); // Friday
    snapAppointment('approved', '2026-11-07 09:00:00'); // Saturday
    snapAppointment('approved', '2026-11-09 09:00:00'); // next Monday
    snapAppointment('cancelled', '2026-11-05 09:00:00'); // cancelled

    expect(snap()['summary']['upcomingAppointments'])->toBe(2);
});

it('counts the coming Monday to Friday on a Saturday', function () {
    Carbon::setTestNow('2026-11-07 10:00:00'); // Saturday

    snapAppointment('approved', '2026-11-06 09:00:00'); // Friday just gone
    snapAppointment('approved', '2026-11-09 09:00:00'); // Monday
    snapAppointment('approved', '2026-11-13 16:00:00'); // Friday
    snapAppointment('approved', '2026-11-14 09:00:00'); // following Saturday

    expect(snap()['summary']['upcomingAppointments'])->toBe(2);
});

it('counts the coming Monday to Friday late on Sunday night', function () {
    Carbon::setTestNow('2026-11-08 23:59:00'); // Sunday night

    snapAppointment('approved', '2026-11-08 09:00:00'); // Sunday itself
    snapAppointment('approved', '2026-11-09 09:00:00'); // Monday
    snapAppointment('approved', '2026-11-13 16:00:00'); // Friday
    snapAppointment('approved', '2026-11-16 09:00:00'); // Monday after

    expect(snap()['summary']['upcomingAppointments'])->toBe(2);
});

it('starts a new upcoming week on Monday', function () {
    Carbon::setTestNow('2026-11-09 00:00:00'); // Monday, midnight

    snapAppointment('approved', '2026-11-06 16:00:00'); // last Friday
    snapAppointment('approved', '2026-11-09 09:00:00'); // today

    expect(snap()['summary']['upcomingAppointments'])->toBe(1);
});

// ---- Rejected: current calendar month --------------------------------------

it('lists and counts rejected requests for the current month only', function () {
    Carbon::setTestNow('2026-11-30 12:00:00');

    $tooEarly = touchedAt(snapAppointment('rejected', '2026-11-10 09:00:00'), '2026-10-31 23:59:59');
    $first = touchedAt(snapAppointment('rejected', '2026-11-10 09:00:00'), '2026-11-01 00:00:00');
    $last = touchedAt(snapAppointment('rejected', '2026-11-10 09:00:00'), '2026-11-30 23:59:59');
    $pending = snapAppointment('pending', '2026-11-10 09:00:00');

    $result = snap();
    $ids = $result['rejectedRequests']->pluck('id')->all();

    expect($result['summary']['rejectedRequests'])->toBe(2)
        ->and($ids)->toContain($first->id, $last->id)
        ->and($ids)->not->toContain($tooEarly->id, $pending->id);
});

it('resets the rejected count on the 1st', function () {
    touchedAt(snapAppointment('rejected', '2026-11-10 09:00:00'), '2026-11-30 23:59:59');

    Carbon::setTestNow('2026-12-01 00:00:00');

    expect(snap()['summary']['rejectedRequests'])->toBe(0);
});

// ---- Approved: scheduled this calendar month -------------------------------

it('counts approved requests scheduled in the current month only', function () {
    Carbon::setTestNow('2026-11-15 12:00:00');

    snapAppointment('approved', '2026-10-31 16:00:00');
    snapAppointment('approved', '2026-11-01 09:00:00');
    snapAppointment('approved', '2026-11-30 16:00:00');
    snapAppointment('approved', '2026-12-01 09:00:00');
    snapAppointment('pending', '2026-11-15 09:00:00');

    expect(snap()['summary']['approvedRequests'])->toBe(2);
});

// ---- Unchanged and branch scoping -------------------------------------------

it('keeps pending unbounded by date', function () {
    Carbon::setTestNow('2026-11-04 08:00:00');

    snapAppointment('pending', '2026-09-01 09:00:00');
    snapAppointment('pending', '2027-01-04 09:00:00');

    expect(snap()['summary']['pendingRequests'])->toBe(2);
});

it('scopes every window to the branch', function () {
    Carbon::setTestNow('2026-11-04 08:00:00');

    snapAppointment('approved', '2026-11-05 09:00:00', ['clinic_branch' => 'Other Clinic']);
    touchedAt(snapAppointment('rejected', '2026-11-05 09:00:00', ['clinic_branch' => 'Other Clinic']), '2026-11-02 09:00:00');
    snapAppointment('approved', '2026-11-05 09:00:00');

    $mine = snap('ST Clinic')['summary'];
    $all = snap(null)['summary'];

    expect($mine['upcomingAppointments'])->toBe(1)
        ->and($mine['approvedRequests'])->toBe(1)
        ->and($mine['rejectedRequests'])->toBe(0)
        ->and($all['upcomingAppointments'])->toBe(3)
        ->and($all['approvedRequests'])->toBe(2)
        ->and($all['rejectedRequests'])->toBe(1);
});

// ---- Request row fields ------------------------------------------------------

it('sends the service type and when the request was made', function () {
    Carbon::setTestNow('2026-11-04 08:00:00');
    $appointment = snapAppointment('pending', '2026-11-05 09:00:00', ['appointment_type' => 'Medical Consultation']);

    $row = snap()['pendingRequests']->firstWhere('id', $appointment->id);

    expect($row['appointment_type'])->toBe('Medical Consultation')
        ->and($row['created_at'])->toBe($appointment->created_at->toIso8601String());
});

// ---- Who acted ---------------------------------------------------------------

it('records the logged-in staff account on approve, reject and reschedule', function () {
    $user = staffUser();
    $staffId = $user->clinicStaff->id;

    $toApprove = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $toReject = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $toReschedule = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $slot = openSlotAt(now()->addWeek()->setTime(11, 0));

    $this->actingAs($user)->patchJson("/clinic/appointments/{$toApprove->id}/approve")->assertOk();
    $this->actingAs($user)->patchJson("/clinic/appointments/{$toReject->id}/reject", ['remark' => 'Fully booked.'])->assertOk();
    $this->actingAs($user)->patchJson("/clinic/appointments/{$toReschedule->id}/reschedule", [
        'remark' => 'Provider out.',
        'proposed_scheduled_at' => $slot->toDateTimeString(),
    ])->assertOk();

    expect($toApprove->refresh()->approved_by)->toBe($staffId)
        ->and($toApprove->rejected_by)->toBeNull()
        ->and($toReject->refresh()->rejected_by)->toBe($staffId)
        ->and($toReject->approved_by)->toBeNull()
        ->and($toReschedule->refresh()->rescheduled_by)->toBe($staffId);
});

it('shows the rejecting staff name on rejected rows only', function () {
    $user = staffUser();
    $rejected = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $legacy = touchedAt(snapAppointment('rejected', now()->addDays(2)->setTime(9, 0)->toDateTimeString()), now()->toDateTimeString());

    $this->actingAs($user)->patchJson("/clinic/appointments/{$rejected->id}/reject", ['remark' => 'No.'])->assertOk();

    $rows = snap()['rejectedRequests'];

    expect($rows->firstWhere('id', $rejected->id)['rejected_by_name'])->toBe($user->name)
        ->and($rows->firstWhere('id', $legacy->id)['rejected_by_name'])->toBeNull();
});

it('keeps the name when the staff member is later removed', function () {
    $user = staffUser();
    $appointment = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());

    $this->actingAs($user)->patchJson("/clinic/appointments/{$appointment->id}/reject", ['remark' => 'No.'])->assertOk();
    $user->clinicStaff->delete();

    expect(snap()['rejectedRequests']->firstWhere('id', $appointment->id)['rejected_by_name'])->toBe($user->name);
});

// ---- Patient privacy -----------------------------------------------------------

function snapKeysDeep(mixed $value): array
{
    if (! is_array($value)) {
        return [];
    }

    $keys = [];
    foreach ($value as $key => $child) {
        $keys[] = (string) $key;
        $keys = array_merge($keys, snapKeysDeep($child));
    }

    return $keys;
}

it('never sends the acted-by columns to patient pages', function () {
    $user = staffUser();
    $student = Student::query()->create([
        'student_number' => 202609999,
        'first_name' => 'Privacy',
        'last_name' => 'Student',
        'email' => 'privacy@example.com',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
    $staffId = $user->clinicStaff->id;

    foreach (['approved', 'rejected', 'pending'] as $status) {
        snapAppointment($status, now()->addDays(3)->setTime(9, 0)->toDateTimeString(), [
            'student_number' => $student->student_number,
            'approved_by' => $staffId,
            'rejected_by' => $staffId,
            'rescheduled_by' => $staffId,
        ]);
    }

    $forbidden = ['approved_by', 'rejected_by', 'rescheduled_by', 'rejected_by_name', 'approvedBy', 'rejectedBy', 'rescheduledBy'];

    foreach (['/student/home', '/student/appointments', '/student/appointments/history'] as $url) {
        $this->actingAs($student, 'student')->get($url)->assertInertia(function (Assert $page) use ($url, $forbidden) {
            $leaks = array_values(array_intersect(snapKeysDeep($page->toArray()['props']), $forbidden));

            expect($leaks)->toBe([], "{$url} leaked an acted-by key");
        });
    }
});

// ---- Slot closures and updateStatus -------------------------------------------

it('records the closing staff account on appointments rejected by a slot closure', function () {
    Queue::fake();

    $user = staffUser();
    $date = now()->addDays(5)->toDateString();

    \App\Models\ClinicAvailability::query()->create([
        'date' => $date,
        'is_open' => true,
        'clinic_branch' => 'ST Clinic',
        'slots' => ['09:00' => true, '11:00' => true],
    ]);
    // SQLite stores the cast date with a time part; the controller looks up by Y-m-d.
    \Illuminate\Support\Facades\DB::table('clinic_availabilities')
        ->where('date', $date.' 00:00:00')
        ->update(['date' => $date]);

    $closed = snapAppointment('pending', $date.' 09:00:00', [], true);
    $untouched = snapAppointment('pending', $date.' 11:00:00', [], true);

    $this->actingAs($user)->postJson('/clinic/availabilities/bulk?branch='.urlencode('ST Clinic'), [
        'updates' => [['date' => $date, 'is_open' => true, 'slots' => ['11:00']]],
        'remark' => 'Closed that morning.',
    ])->assertOk();

    expect($closed->refresh()->status)->toBe('rejected')
        ->and($closed->rejected_by)->toBe($user->clinicStaff->id)
        ->and($untouched->refresh()->status)->toBe('pending')
        ->and($untouched->rejected_by)->toBeNull();

    expect($closed->rejectedBy->user->name)->toBe($user->name);

    // The note was written by a bulk update, so it must still read back
    // through the model and the snapshot.
    expect($closed->rejection_note)->toBe('Closed that morning.');

    $row = snap()['rejectedRequests']->firstWhere('id', $closed->id);
    expect($row['rejection_note'])->toBe('Closed that morning.')
        ->and($row['rejected_by_name'])->toBe($user->name);
});

it('reads a legacy rejection note that was stored unencrypted instead of throwing', function () {
    $legacy = snapAppointment('rejected', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $fine = snapAppointment('rejected', now()->addDays(2)->setTime(9, 0)->toDateTimeString(), [
        'rejection_note' => 'Stored through the model.',
    ]);

    // What older slot closures left behind: plain text past the encrypted cast.
    \Illuminate\Support\Facades\DB::table('student_appointments')
        ->where('id', $legacy->id)
        ->update(['rejection_note' => 'Old plain note.']);

    $rows = snap()['rejectedRequests'];

    expect($rows->firstWhere('id', $legacy->id)['rejection_note'])->toBe('Old plain note.')
        ->and($rows->firstWhere('id', $fine->id)['rejection_note'])->toBe('Stored through the model.');
});

it('cannot approve or reject through updateStatus, so no actor needs recording there', function () {
    $user = staffUser();
    $pending = snapAppointment('pending', now()->addDays(2)->setTime(9, 0)->toDateTimeString());
    $approved = snapAppointment('approved', now()->addDays(2)->setTime(9, 0)->toDateTimeString());

    // pending -> approved is not an allowed transition on this endpoint.
    $this->actingAs($user)->patchJson("/clinic/appointments/{$pending->id}/status", ['status' => 'approved'])->assertStatus(409);
    // rejected is not an accepted value at all.
    $this->actingAs($user)->patchJson("/clinic/appointments/{$pending->id}/status", ['status' => 'rejected'])->assertStatus(422);
    $this->actingAs($user)->patchJson("/clinic/appointments/{$approved->id}/status", ['status' => 'approved'])->assertStatus(409);

    expect($pending->refresh()->status)->toBe('pending')
        ->and($pending->approved_by)->toBeNull()
        ->and($pending->rejected_by)->toBeNull();
});

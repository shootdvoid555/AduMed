<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentStatusChangedNotification;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function pageStudent(int $number = 202600400): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Page',
        'last_name' => 'Student',
        'email' => "page{$number}@example.com",
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

$GLOBALS['notifPageDayOffset'] = 0;

function appointmentFor(Student $student, string $status, ?string $note, ?string $updatedAt = null): StudentAppointment
{
    $appointment = StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(2 + $GLOBALS['notifPageDayOffset']++)->setTime(9, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => $status,
        'rejection_note' => $note,
    ]);

    if ($updatedAt !== null) {
        // Timestamps are managed, so the legacy cut-off has to be forced.
        StudentAppointment::query()->whereKey($appointment->id)->update(['updated_at' => $updatedAt]);
    }

    return $appointment->refresh();
}

it('shows real notifications alongside pre-deploy rejection notes', function () {
    $student = pageStudent();

    // Predates the deploy — only ever existed in the rejection_note column.
    appointmentFor($student, 'rejected', 'Closed for a holiday.', '2026-01-05 10:00:00');

    // Post-deploy: a real notification.
    $recent = appointmentFor($student, 'approved', null);
    $student->notify(new AppointmentStatusChangedNotification($recent, 'approved'));

    $this->actingAs($student, 'student')
        ->get('/student/appointments/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->component('StudentAppointments/Notifications')
            ->has('notifications', 2)
            ->where('notificationCount', 2));
});

it('does not double-count a post-deploy rejection note as a legacy entry', function () {
    $student = pageStudent(202600401);

    $appointment = appointmentFor($student, 'rejected', 'The dentist is on leave.');
    $student->notify(new AppointmentStatusChangedNotification($appointment, 'rejected', 'The dentist is on leave.'));

    $this->actingAs($student, 'student')
        ->get('/student/appointments/notifications')
        ->assertInertia(fn (Assert $page) => $page->has('notifications', 1));
});

it('marks a notification read and opens its booking on the calendar without destroying the clinic remark', function () {
    $student = pageStudent(202600402);

    $appointment = appointmentFor($student, 'rejected', 'The clinic is closed that week.');
    $student->notify(new AppointmentStatusChangedNotification($appointment, 'rejected', 'The clinic is closed that week.'));

    $notification = $student->notifications()->firstOrFail();

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$notification->id}/read-notification")
        ->assertRedirect(route('student.appointments.index', ['booking' => $appointment->id]));

    expect($student->unreadNotifications()->count())->toBe(0)
        // The audit trail of *why* an appointment was rejected must survive a
        // patient dismissing the message from their inbox.
        ->and($appointment->fresh()->rejection_note)->toBe('The clinic is closed that week.');
});

it('will not let a patient read someone else\'s notification', function () {
    $owner = pageStudent(202600403);
    $intruder = pageStudent(202600404);

    $appointment = appointmentFor($owner, 'rejected', 'Closed.');
    $owner->notify(new AppointmentStatusChangedNotification($appointment, 'rejected', 'Closed.'));

    $notification = $owner->notifications()->firstOrFail();

    $this->actingAs($intruder, 'student')
        ->patch("/student/appointments/{$notification->id}/read-notification")
        ->assertNotFound();

    expect($owner->unreadNotifications()->count())->toBe(1);
});

it('counts only unread notifications in the badge', function () {
    $student = pageStudent(202600405);

    foreach (['approved', 'rejected'] as $status) {
        $appointment = appointmentFor($student, $status, null);
        $student->notify(new AppointmentStatusChangedNotification($appointment, $status));
    }

    $student->notifications()->firstOrFail()->markAsRead();

    $this->actingAs($student, 'student')
        ->get('/student/appointments')
        ->assertInertia(fn (Assert $page) => $page->where('notificationCount', 1));
});

it('mark as read with stay keeps the patient in the inbox and leaves other notifications unread', function () {
    $student = pageStudent(202600406);

    foreach (['approved', 'rejected'] as $status) {
        $appointment = appointmentFor($student, $status, null);
        $student->notify(new AppointmentStatusChangedNotification($appointment, $status));
    }

    $target = $student->notifications()->firstOrFail();

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$target->id}/read-notification?stay=1")
        ->assertRedirect(route('student.appointments.notifications'));

    expect($student->unreadNotifications()->count())->toBe(1)
        ->and($target->fresh()->read_at)->not->toBeNull();
});

it('exposes the appointment id on each notification', function () {
    $student = pageStudent(202600407);
    $appointment = appointmentFor($student, 'approved', null);
    $student->notify(new AppointmentStatusChangedNotification($appointment, 'approved'));

    $this->actingAs($student, 'student')
        ->get('/student/appointments/notifications')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.0.appointment_id', $appointment->id));
});

it('shows the notified booking as a read-only highlighted day on the booking page', function () {
    $student = pageStudent(202600413);
    $appointment = appointmentFor($student, 'rejected', 'Closed.');

    $this->actingAs($student, 'student')
        ->get('/student/appointments?booking='.$appointment->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('focusedBooking.id', $appointment->id)
            ->where('focusedBookingMissing', false)
            ->has('appointments.data', 1));

    expect($appointment->fresh()->status)->toBe('rejected');
});

it('treats another patient or a deleted booking as missing on the booking page', function () {
    $owner = pageStudent(202600414);
    $other = pageStudent(202600415);
    $theirs = appointmentFor($owner, 'approved', null);

    foreach ([$theirs->id, 999999] as $id) {
        $this->actingAs($other, 'student')
            ->get('/student/appointments?booking='.$id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('focusedBooking', null)
                ->where('focusedBookingMissing', true));
    }
});

it('focuses the notified appointment in Appointment History', function () {
    $student = pageStudent(202600408);
    $appointment = appointmentFor($student, 'rejected', 'Closed.');

    $this->actingAs($student, 'student')
        ->get('/student/appointments/history?appointment='.$appointment->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('focusedId', $appointment->id)
            ->where('focusMissing', false)
            ->where('appointments.0.id', $appointment->id));

    expect($appointment->fresh()->status)->toBe('rejected');
});

it('treats another patient or a deleted appointment as missing in history', function () {
    $owner = pageStudent(202600409);
    $other = pageStudent(202600410);
    $theirs = appointmentFor($owner, 'approved', null);

    foreach ([$theirs->id, 999999] as $id) {
        $this->actingAs($other, 'student')
            ->get('/student/appointments/history?appointment='.$id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('focusedId', null)
                ->where('focusMissing', true)
                ->has('appointments', 0));
    }

    $this->actingAs($other, 'student')
        ->get('/student/appointments/history')
        ->assertInertia(fn (Assert $page) => $page->where('focusMissing', false));
});

it('opens the history page that holds the notified appointment, across pages without gaps or repeats', function () {
    $student = pageStudent(202600411);
    $ids = [];

    foreach (['completed', 'rejected', 'completed', 'rejected', 'cancelled', 'missed', 'pending', 'approved', 'rescheduled', 'completed', 'rejected', 'pending'] as $status) {
        $ids[] = appointmentFor($student, $status, null)->id;
    }

    $expected = array_reverse($ids); // soonest appointment first

    $first = $this->actingAs($student, 'student')->get('/student/appointments/history');
    $first->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 12)
        ->where('pagination.last_page', 2)
        ->has('appointments', 10)
        ->where('appointments.0.id', $expected[0]));

    // The oldest appointment sits on page 2; the notification link must land there.
    $second = $this->actingAs($student, 'student')->get('/student/appointments/history?appointment='.$ids[0]);
    $second->assertInertia(fn (Assert $page) => $page
        ->has('appointments', 2)
        ->where('focusedId', $ids[0]));

    $seen = collect($first->inertiaProps('appointments'))->pluck('id')
        ->merge(collect($second->inertiaProps('appointments'))->pluck('id'))
        ->all();

    expect($seen)->toBe($expected);
});

it('filters history by status on the server and ignores the filter when focusing a record', function () {
    $student = pageStudent(202600412);
    $approved = appointmentFor($student, 'approved', null);
    appointmentFor($student, 'pending', null);

    $this->actingAs($student, 'student')
        ->get('/student/appointments/history?status=pending')
        ->assertInertia(fn (Assert $page) => $page->has('appointments', 1)->where('selectedStatus', 'pending'));

    $this->actingAs($student, 'student')
        ->get('/student/appointments/history?status=pending&appointment='.$approved->id)
        ->assertInertia(fn (Assert $page) => $page->where('selectedStatus', 'all')->where('focusedId', $approved->id));
});

it('deletes only the chosen notification and leaves the appointment untouched', function () {
    $student = pageStudent(202600420);

    $keep = appointmentFor($student, 'approved', null);
    $gone = appointmentFor($student, 'rejected', 'Closed that week.');
    $student->notify(new AppointmentStatusChangedNotification($keep, 'approved'));
    $student->notify(new AppointmentStatusChangedNotification($gone, 'rejected', 'Closed that week.'));

    $target = $student->notifications()->get()->first(fn ($n) => $n->data['appointment_id'] === $gone->id);

    $this->actingAs($student, 'student')
        ->delete("/student/appointments/{$target->id}/notification")
        ->assertRedirect(route('student.appointments.notifications'));

    expect($student->notifications()->count())->toBe(1)
        ->and($student->notifications()->first()->data['appointment_id'])->toBe($keep->id)
        ->and($gone->fresh()->status)->toBe('rejected')
        ->and($gone->fresh()->rejection_note)->toBe('Closed that week.');

    $this->actingAs($student, 'student')
        ->get('/student/appointments/history')
        ->assertInertia(fn (Assert $page) => $page->has('appointments', 2));

    $this->actingAs($student, 'student')
        ->get('/student/appointments/notifications')
        ->assertInertia(fn (Assert $page) => $page->has('notifications', 1));
});

it('will not let a patient delete someone else\'s notification', function () {
    $owner = pageStudent(202600421);
    $intruder = pageStudent(202600422);

    $appointment = appointmentFor($owner, 'approved', null);
    $owner->notify(new AppointmentStatusChangedNotification($appointment, 'approved'));
    $notification = $owner->notifications()->firstOrFail();

    $this->actingAs($intruder, 'student')
        ->delete("/student/appointments/{$notification->id}/notification")
        ->assertNotFound();

    expect($owner->notifications()->count())->toBe(1);
});

it('refuses to delete a legacy remark so the clinic record survives', function () {
    $student = pageStudent(202600423);
    $appointment = appointmentFor($student, 'rejected', 'Old remark.', '2026-01-01 00:00:00');

    $this->actingAs($student, 'student')
        ->delete("/student/appointments/legacy-{$appointment->id}/notification")
        ->assertNotFound();

    expect($appointment->fresh()->rejection_note)->toBe('Old remark.');
});

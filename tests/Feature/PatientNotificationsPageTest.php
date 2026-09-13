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
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function appointmentFor(Student $student, string $status, ?string $note, ?string $updatedAt = null): StudentAppointment
{
    $appointment = StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(random_int(2, 60))->setTime(9, 0),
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

it('marks a notification read on dismiss without destroying the clinic remark', function () {
    $student = pageStudent(202600402);

    $appointment = appointmentFor($student, 'rejected', 'The clinic is closed that week.');
    $student->notify(new AppointmentStatusChangedNotification($appointment, 'rejected', 'The clinic is closed that week.'));

    $notification = $student->notifications()->firstOrFail();

    $this->actingAs($student, 'student')
        ->delete("/student/appointments/{$notification->id}/dismiss-notification")
        ->assertRedirect(route('student.appointments.notifications'));

    expect($student->unreadNotifications()->count())->toBe(0)
        // The audit trail of *why* an appointment was rejected must survive a
        // patient dismissing the message from their inbox.
        ->and($appointment->fresh()->rejection_note)->toBe('The clinic is closed that week.');
});

it('will not let a patient dismiss someone else\'s notification', function () {
    $owner = pageStudent(202600403);
    $intruder = pageStudent(202600404);

    $appointment = appointmentFor($owner, 'rejected', 'Closed.');
    $owner->notify(new AppointmentStatusChangedNotification($appointment, 'rejected', 'Closed.'));

    $notification = $owner->notifications()->firstOrFail();

    $this->actingAs($intruder, 'student')
        ->delete("/student/appointments/{$notification->id}/dismiss-notification")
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

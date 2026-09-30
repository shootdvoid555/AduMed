<?php

use App\Jobs\ExpireRescheduleOffersJob;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\User;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Notifications\RescheduleOfferExpiredNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function offerStudent(int $number = 202607000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Offer',
        'last_name' => 'Student',
        'email' => "offer{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

function pendingFor(Student $student): StudentAppointment
{
    return StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(2)->setTime(9, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);
}

function offerSlot(StudentAppointment $appointment, Student|\App\Models\Employee $patient, ?\Illuminate\Support\Carbon $at = null): \Illuminate\Support\Carbon
{
    $at ??= openSlotAt(now()->addWeek()->setTime(11, 0));

    test()->actingAs(staffUser())
        ->patchJson("/clinic/appointments/{$appointment->id}/reschedule", [
            'remark' => 'The dentist is out that morning.',
            'proposed_scheduled_at' => $at->toDateTimeString(),
        ])->assertOk();

    return $at;
}

it('records the offered slot and a deadline when staff reschedule', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = openSlotAt(now()->addWeek()->setTime(11, 0));

    $this->actingAs(staffUser())
        ->patchJson("/clinic/appointments/{$appointment->id}/reschedule", [
            'remark' => 'The dentist is out that morning.',
            'proposed_scheduled_at' => $slot->toDateTimeString(),
        ])->assertOk();

    $appointment->refresh();

    expect($appointment->status)->toBe('rescheduled')
        ->and($appointment->proposed_scheduled_at->toDateTimeString())->toBe($slot->toDateTimeString())
        ->and($appointment->reschedule_offer_expires_at)->not->toBeNull()
        ->and($appointment->hasOutstandingOffer())->toBeTrue();
});

it('requires a proposed slot', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);

    $this->actingAs(staffUser())
        ->patchJson("/clinic/appointments/{$appointment->id}/reschedule", ['remark' => 'No slot named.'])
        ->assertStatus(422);

    expect($appointment->refresh()->status)->toBe('pending');
});

it('refuses a slot the clinic has not opened', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);

    $this->actingAs(staffUser())
        ->patchJson("/clinic/appointments/{$appointment->id}/reschedule", [
            'remark' => 'Closed that day.',
            'proposed_scheduled_at' => now()->addWeek()->setTime(11, 0)->toDateTimeString(),
        ])->assertStatus(422);

    expect($appointment->refresh()->status)->toBe('pending');
});

it('refuses a slot that is already booked', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = openSlotAt(now()->addWeek()->setTime(11, 0));

    StudentAppointment::query()->create([
        'student_number' => offerStudent(202607001)->student_number,
        'full_name' => 'Someone Else',
        'id_number' => '202607001',
        'scheduled_at' => $slot,
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);

    $this->actingAs(staffUser())
        ->patchJson("/clinic/appointments/{$appointment->id}/reschedule", [
            'remark' => 'Moving you.',
            'proposed_scheduled_at' => $slot->toDateTimeString(),
        ])->assertStatus(422);
});

it('holds the offered slot against other patients booking it', function () {
    $student = offerStudent();
    $slot = offerSlot(pendingFor($student), $student);

    $other = offerStudent(202607002);

    // The real booking path, not just the model rule: a held slot has to be
    // refused at the same place a double-booking would be.
    $this->actingAs($other, 'student')
        ->post('/student/appointments', [
            'full_name' => $other->name,
            'id_number' => (string) $other->student_number,
            'scheduled_at' => $slot->toDateTimeString(),
            'appointment_type' => 'General',
            'clinic_branch' => 'ST Clinic',
        ])
        ->assertSessionHasErrors('scheduled_at');

    expect(StudentAppointment::query()->where('student_number', $other->student_number)->count())->toBe(0);
});

it('lets the slot be booked again once the offer is declined', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/decline-reschedule");

    $other = offerStudent(202607004);

    $this->actingAs($other, 'student')
        ->post('/student/appointments', [
            'full_name' => $other->name,
            'id_number' => (string) $other->student_number,
            'scheduled_at' => $slot->toDateTimeString(),
            'appointment_type' => 'General',
            'clinic_branch' => 'ST Clinic',
        ])
        ->assertSessionHasNoErrors();

    expect(StudentAppointment::query()->where('student_number', $other->student_number)->count())->toBe(1);
});

it('frees the original slot once an offer replaces it', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $original = $appointment->scheduled_at;

    offerSlot($appointment, $student);

    expect(StudentAppointment::slotIsTaken($original, 'ST Clinic'))->toBeFalse();
});

it('moves the appointment onto the offered slot when the patient accepts', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('student.home'));

    $appointment->refresh();

    expect($appointment->status)->toBe('approved')
        ->and($appointment->scheduled_at->toDateTimeString())->toBe($slot->toDateTimeString())
        ->and($appointment->proposed_scheduled_at)->toBeNull()
        ->and($appointment->reschedule_offer_expires_at)->toBeNull();
});

it('accepts an offer for a slot whose only other appointment was rejected', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    // A rejected row releases its slot as far as the application is concerned,
    // so the accept must not trip over it on the way in.
    StudentAppointment::query()->create([
        'student_number' => offerStudent(202607010)->student_number,
        'full_name' => 'Turned Away',
        'id_number' => '202607010',
        'scheduled_at' => $slot,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'status' => 'rejected',
    ]);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('student.home'));

    $appointment->refresh();

    expect($appointment->status)->toBe('approved')
        ->and($appointment->scheduled_at->toDateTimeString())->toBe($slot->toDateTimeString());
});

it('refuses the offer when the patient already holds another appointment of that type', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $appointment->update(['type_semester' => '2026-1']);
    offerSlot($appointment, $student);

    // Booked while the offer sat unanswered: accepting would put the patient
    // back over the one-per-type-per-semester rule.
    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(3)->setTime(15, 0),
        'appointment_type' => 'Cleaning',
        'type_semester' => '2026-1',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('student.home'))
        ->assertSessionHas('status', fn (string $message) => str_contains($message, 'already have another appointment'));

    expect($appointment->refresh()->status)->toBe('rescheduled')
        ->and($appointment->proposed_scheduled_at)->not->toBeNull();
});

it('refuses the offer when the patient already holds a dental appointment of a different type', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $appointment->update(['type_semester' => '2026-1']);
    offerSlot($appointment, $student);

    // Booked while the Cleaning offer sat unanswered: accepting it would put
    // the patient over the one-dental-service-per-semester rule, even though
    // Pasta is a different appointment_type and a different branch.
    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(3)->setTime(15, 0),
        'appointment_type' => 'Pasta',
        'type_semester' => '2026-1',
        'clinic_branch' => 'SV Clinic',
        'status' => 'pending',
    ]);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('student.home'))
        ->assertSessionHas('status', fn (string $message) => str_contains($message, 'already have another appointment'));

    expect($appointment->refresh()->status)->toBe('rescheduled')
        ->and($appointment->proposed_scheduled_at)->not->toBeNull();
});

it('lets an employee accept an offer for a slot another appointment was rejected from', function () {
    $employee = \App\Models\Employee::query()->create([
        'employee_number' => 2026007001,
        'first_name' => 'Offer',
        'last_name' => 'Employee',
        'email' => 'offer.employee@example.com',
        'phone' => '09171234569',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
    ]);

    $appointment = StudentAppointment::query()->create([
        'employee_number' => $employee->employee_number,
        'full_name' => $employee->name,
        'id_number' => (string) $employee->employee_number,
        'scheduled_at' => now()->addDays(2)->setTime(13, 0),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'pending',
    ]);

    $slot = offerSlot($appointment, $employee);

    StudentAppointment::query()->create([
        'student_number' => offerStudent(202607011)->student_number,
        'full_name' => 'Turned Away',
        'id_number' => '202607011',
        'scheduled_at' => $slot,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'status' => 'rejected',
    ]);

    $this->actingAs($employee, 'employee')
        ->patch("/employee/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('employee.home'));

    expect($appointment->refresh()->status)->toBe('approved')
        ->and($appointment->scheduled_at->toDateTimeString())->toBe($slot->toDateTimeString());
});

it('cancels the request and releases the slot when the patient declines', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/decline-reschedule")
        ->assertRedirect(route('student.home'));

    $appointment->refresh();

    expect($appointment->status)->toBe('cancelled')
        ->and($appointment->proposed_scheduled_at)->toBeNull()
        ->and(StudentAppointment::slotIsTaken($slot, 'ST Clinic'))->toBeFalse();
});

it('does not let one patient answer another patient\'s offer', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    offerSlot($appointment, $student);

    $this->actingAs(offerStudent(202607003), 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertForbidden();

    expect($appointment->refresh()->status)->toBe('rescheduled');
});

it('refuses to accept an offer that has already expired', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    offerSlot($appointment, $student);

    $appointment->update(['reschedule_offer_expires_at' => now()->subMinute()]);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/accept-reschedule")
        ->assertRedirect(route('student.home'));

    expect($appointment->refresh()->status)->toBe('rescheduled')
        ->and($appointment->scheduled_at->toDateTimeString())->not->toBe($appointment->proposed_scheduled_at->toDateTimeString());
});

it('cancels and notifies when an offer lapses unanswered', function () {
    Notification::fake();

    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $appointment->update(['reschedule_offer_expires_at' => now()->subMinute()]);

    (new ExpireRescheduleOffersJob)->handle();

    $appointment->refresh();

    expect($appointment->status)->toBe('cancelled')
        ->and($appointment->proposed_scheduled_at)->toBeNull()
        ->and(StudentAppointment::slotIsTaken($slot, 'ST Clinic'))->toBeFalse();

    Notification::assertSentTo($student, RescheduleOfferExpiredNotification::class);
});

it('leaves offers that are still open alone', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    offerSlot($appointment, $student);

    (new ExpireRescheduleOffersJob)->handle();

    expect($appointment->refresh()->status)->toBe('rescheduled');
});

it('names the offered slot in the notification the patient receives', function () {
    Notification::fake();

    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    Notification::assertSentTo($student, AppointmentStatusChangedNotification::class, function ($notification) use ($student, $slot) {
        $payload = $notification->toArray($student);
        $sms = $notification->toSms($student);

        return $payload['proposed_scheduled_at'] !== null
            && str_contains($payload['message'], $slot->format('F j, Y'))
            && str_contains($sms, $slot->format('M j'))
            && strlen($sms) <= 160;
    });
});

it('shows the outstanding offer on the patient home page', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $this->actingAs($student, 'student')
        ->get('/student/home')
        ->assertInertia(fn ($page) => $page
            ->where('rescheduleOffer.id', $appointment->id)
            ->where('rescheduleOffer.proposed_scheduled_at', $slot->format('Y-m-d H:i:s'))
            // The stale original time must not also be advertised as upcoming.
            ->has('upcomingAppointments', 0));
});

it('does not grey out a slot whose only appointment was rejected', function () {
    $student = offerStudent();
    $slot = now()->addDays(5)->setTime(13, 0);

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => $slot,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'status' => 'rejected',
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/appointments')
        ->assertInertia(fn ($page) => $page
            ->where('allBookedTimes', fn ($times) => ! in_array($slot->format('Y-m-d H:i:s'), $times['ST Clinic'] ?? [], true)));

    expect(StudentAppointment::slotIsTaken($slot, 'ST Clinic'))->toBeFalse();
});

it('does not grey out a cancelled slot either', function () {
    $student = offerStudent();
    $slot = now()->addDays(5)->setTime(15, 0);

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => $slot,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'status' => 'cancelled',
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/appointments')
        ->assertInertia(fn ($page) => $page
            ->where('allBookedTimes', fn ($times) => ! in_array($slot->format('Y-m-d H:i:s'), $times['ST Clinic'] ?? [], true)));
});

it('still greys out a genuinely booked slot', function () {
    $student = offerStudent();
    $slot = now()->addDays(6)->setTime(9, 0);

    StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => $slot,
        'appointment_type' => 'General',
        'clinic_branch' => 'ST Clinic',
        'status' => 'approved',
    ]);

    $this->actingAs($student, 'student')
        ->get('/student/appointments')
        ->assertInertia(fn ($page) => $page
            ->where('allBookedTimes', fn ($times) => in_array($slot->format('Y-m-d H:i:s'), $times['ST Clinic'] ?? [], true)));
});

it('greys out a slot held by a live reschedule offer', function () {
    $student = offerStudent();
    $slot = offerSlot(pendingFor($student), $student);

    // The other patient must see the held slot as unavailable rather than
    // picking it and being refused by validation a moment later.
    $this->actingAs(offerStudent(202607005), 'student')
        ->get('/student/appointments')
        ->assertInertia(fn ($page) => $page
            ->where('allBookedTimes', fn ($times) => in_array($slot->format('Y-m-d H:i:s'), $times['ST Clinic'] ?? [], true)));
});

it('stops greying out the held slot once the offer is declined', function () {
    $student = offerStudent();
    $appointment = pendingFor($student);
    $slot = offerSlot($appointment, $student);

    $this->actingAs($student, 'student')
        ->patch("/student/appointments/{$appointment->id}/decline-reschedule");

    $this->actingAs(offerStudent(202607006), 'student')
        ->get('/student/appointments')
        ->assertInertia(fn ($page) => $page
            ->where('allBookedTimes', fn ($times) => ! in_array($slot->format('Y-m-d H:i:s'), $times['ST Clinic'] ?? [], true)));
});

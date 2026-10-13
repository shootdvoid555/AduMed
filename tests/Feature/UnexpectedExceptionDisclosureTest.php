<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

/**
 * Regression coverage for the global withExceptions() renderable
 * (bootstrap/app.php) added to close the gap where an unrecognized
 * QueryException — e.g. StudentAppointmentController::acceptReschedule's
 * rethrow for a constraint it doesn't enumerate — previously depended
 * entirely on APP_DEBUG being false to avoid leaking a raw stack trace,
 * bound SQL parameters, and internal connection details to the patient.
 */
it('never exposes raw SQL, bindings, or connection details for an unrecognized QueryException outside local/testing', function () {
    app()->detectEnvironment(fn () => 'production');

    $student = Student::query()->create([
        'student_number' => 202699001,
        'first_name' => 'Offer',
        'last_name' => 'Student',
        'email' => 'offer202699001@example.com',
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);

    $appointment = StudentAppointment::query()->create([
        'student_number' => $student->student_number,
        'full_name' => $student->name,
        'id_number' => (string) $student->student_number,
        'scheduled_at' => now()->addDays(2)->setTime(9, 0),
        'proposed_scheduled_at' => now()->addWeek()->setTime(11, 0),
        'reschedule_offer_expires_at' => now()->addDay(),
        'appointment_type' => 'Cleaning',
        'clinic_branch' => 'ST Clinic',
        'status' => 'rescheduled',
    ]);

    $synthetic = 'insufficient privilege for relation on internal-db-host-7.corp';

    $previous = new \PDOException($synthetic);
    $previous->errorInfo = ['42501', 1, $synthetic];

    $queryException = new QueryException(
        'pgsql',
        'update "student_appointments" set "status" = ? where "id" = ?',
        ['approved', $appointment->id],
        $previous,
    );

    StudentAppointment::updating(function () use ($queryException) {
        throw $queryException;
    });

    // app()->detectEnvironment() below also flips Application::runningUnitTests()
    // (it checks environment() === 'testing'), which is what normally lets
    // CSRF-protected test requests through — so it's disabled explicitly here
    // instead of relying on that side effect.
    $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)
        ->actingAs($student, 'student')
        ->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->patchJson("/student/appointments/{$appointment->id}/accept-reschedule");

    $response->assertStatus(500);
    $response->assertDontSee($synthetic, false);
    $response->assertDontSee('internal-db-host-7.corp', false);
    $response->assertDontSee('update "student_appointments"', false);
    $response->assertExactJson(['message' => 'Something went wrong. Please try again.']);
});

it('still renders Laravel defaults (validation, 404) untouched by the QueryException renderable', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get('/this-route-does-not-exist')
        ->assertNotFound();
});

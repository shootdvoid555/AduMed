<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Notifications\Notification;

/**
 * One sample of every patient-facing notification, built against an unsaved
 * in-memory patient and appointment.
 *
 * Nothing here touches the database, so a sample is safe to send from
 * production — it is how we check a template renders before a real patient
 * ever sees it. Kept separate from the `notifications:test` command that uses
 * it so the samples stay reusable by anything else that needs to prove
 * delivery without touching clinic data.
 */
final class NotificationSamples
{
    /**
     * Kebab-case keys so they can be typed after `--only`.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'appointment-reminder' => 'Appointment reminder',
            'appointment-approved' => 'Appointment approved',
            'appointment-rejected' => 'Appointment rejected',
            'appointment-rescheduled' => 'Appointment rescheduled',
            'account-created' => 'Account created (activation invite)',
        ];
    }

    /**
     * @return array{patient: Student, notifications: array<string, Notification>}
     */
    public static function build(?string $email, ?string $phone): array
    {
        // Not persisted — these exist only to give the templates something to
        // render. Building a sample changes no clinic data.
        $patient = new Student([
            'student_number' => 202600000,
            'first_name' => 'Sample',
            'last_name' => 'Patient',
            'email' => $email,
            'phone' => $phone,
        ]);
        $patient->student_number = 202600000;

        $appointment = new StudentAppointment([
            'full_name' => 'Sample Patient',
            'id_number' => 202600000,
            'scheduled_at' => now()->addDay()->setTime(9, 0),
            'appointment_type' => 'Cleaning',
            'clinic_branch' => 'ST Clinic',
            'reason' => 'Routine check-up',
            'status' => 'approved',
        ]);

        return [
            'patient' => $patient,
            'notifications' => [
                'appointment-reminder' => new AppointmentReminderNotification($appointment),
                'appointment-approved' => new AppointmentStatusChangedNotification($appointment, 'approved'),
                'appointment-rejected' => new AppointmentStatusChangedNotification($appointment, 'rejected', 'The clinic is closed that afternoon.'),
                'appointment-rescheduled' => new AppointmentStatusChangedNotification($appointment, 'rescheduled', 'Please pick another slot.'),
                'account-created' => new PatientAccountCreatedNotification($patient),
            ],
        ];
    }
}

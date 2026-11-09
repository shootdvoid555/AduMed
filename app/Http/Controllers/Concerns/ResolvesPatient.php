<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Shared plumbing for every controller that serves a logged-in patient.
 *
 * Patients arrive through one of two guards and the difference is almost
 * never interesting — what each page actually wants is "who is this, what do
 * I prefix their route names with, and how many unread notifications do they
 * have". Keeping that in one trait is what lets the home, account and
 * appointment pages agree on the props the shared layout reads.
 */
trait ResolvesPatient
{
    /**
     * Resolve the currently authenticated patient, whichever guard (student or employee) they logged in through.
     */
    protected function resolvePatient(Request $request): Student|Employee
    {
        return $request->user('student') ?? $request->user('employee');
    }

    protected function patientType(Student|Employee $patient): string
    {
        return $patient instanceof Student ? 'student' : 'employee';
    }

    /**
     * The props every patient page passes to ClinicPortalLayout. Spread this
     * into the Inertia::render payload rather than re-listing the four keys.
     *
     * @return array<string, mixed>
     */
    protected function patientProps(Student|Employee $patient): array
    {
        return [
            'patientType' => $this->patientType($patient),
            'studentName' => $patient->name,
            'studentNumber' => $patient->getKey(),
            'notificationCount' => $this->notificationCount($patient),
            // Regular students have no APE requirement — only employees and
            // student assistants do — so the nav item hides itself for them.
            'apeEligible' => $patient instanceof Employee || (bool) $patient->is_student_assistant,
        ];
    }

    /**
     * Cut-off for the legacy rejection_note read. Appointments touched before
     * this deploy predate the notifications table, so their staff remarks are
     * still shown; anything after it arrives as a real notification. Drop the
     * legacy half of this (and legacyNotificationQuery) after a semester.
     */
    protected function legacyNotificationCutoff(): string
    {
        return '2026-09-13 00:00:00';
    }

    protected function notificationCount(Student|Employee $patient): int
    {
        return $patient->unreadNotifications()->count()
            + $this->legacyNotificationQuery($patient)->count();
    }

    /**
     * Appointments whose only record of a clinic remark is the rejection_note
     * column, written before notifications were delivered properly.
     */
    protected function legacyNotificationQuery(Student|Employee $patient): HasMany
    {
        return $patient->appointments()
            ->whereIn('status', ['rejected', 'rescheduled', 'approved'])
            ->whereNotNull('rejection_note')
            ->where('updated_at', '<', $this->legacyNotificationCutoff());
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function databaseNotifications(Student|Employee $patient, int $limit = 100): Collection
    {
        return $patient->notifications()
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn ($notification): array => [
                'id' => $notification->id,
                'legacy' => false,
                'title' => $notification->data['title'] ?? 'Clinic notification',
                'message' => $notification->data['message'] ?? '',
                'scheduled_at' => isset($notification->data['scheduled_at'])
                    ? Carbon::parse($notification->data['scheduled_at'])->format('Y-m-d H:i:s')
                    : null,
                'appointment_id' => isset($notification->data['appointment_id']) ? (int) $notification->data['appointment_id'] : null,
                'appointment_type' => $notification->data['appointment_type'] ?? null,
                'clinic_branch' => $notification->data['clinic_branch'] ?? null,
                'status' => $notification->data['status'] ?? 'info',
                'read' => $notification->read_at !== null,
                'updated_at' => $notification->created_at?->toIso8601String(),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function legacyNotifications(Student|Employee $patient, int $limit = 100): Collection
    {
        return $this->legacyNotificationQuery($patient)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                // Prefixed so it can never collide with a notification UUID,
                // and so the front end can tell the two sources apart.
                'id' => 'legacy-'.$appointment->id,
                'legacy' => true,
                'title' => 'Appointment '.$appointment->status,
                'message' => (string) $appointment->rejection_note,
                'scheduled_at' => ($appointment->scheduled_at ?? $appointment->appointment_date)?->format('Y-m-d H:i:s'),
                'appointment_id' => $appointment->id,
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'read' => false,
                'updated_at' => $appointment->updated_at?->toIso8601String(),
            ]);
    }

    /**
     * Normalise an appointment into the shape every patient-facing list uses.
     *
     * @return array<string, mixed>
     */
    protected function appointmentPayload(StudentAppointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'full_name' => $appointment->full_name,
            'id_number' => $appointment->id_number,
            'scheduled_at' => ($appointment->scheduled_at ?? $appointment->appointment_date)?->format('Y-m-d H:i:s'),
            'reason' => $appointment->reason,
            'appointment_type' => $appointment->appointment_type,
            'clinic_branch' => $appointment->clinic_branch,
            'status' => $appointment->status,
            'rejection_note' => $appointment->rejection_note,
        ];
    }
}

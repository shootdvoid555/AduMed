<?php

namespace App\Http\Controllers\StudentAppointments;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StoreStudentAppointmentRequest;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StudentAppointmentController extends Controller
{
    /**
     * Resolve the currently authenticated patient, whichever guard (student or employee) they logged in through.
     */
    private function resolvePatient(Request $request): Student|Employee
    {
        return $request->user('student') ?? $request->user('employee');
    }

    private function patientType(Student|Employee $patient): string
    {
        return $patient instanceof Student ? 'student' : 'employee';
    }

    /**
     * Cut-off for the legacy rejection_note read. Appointments touched before
     * this deploy predate the notifications table, so their staff remarks are
     * still shown; anything after it arrives as a real notification. Drop the
     * legacy half of this (and LEGACY_NOTIFICATION_CUTOFF) after a semester.
     */
    private const LEGACY_NOTIFICATION_CUTOFF = '2026-09-13 00:00:00';

    private function notificationCount(Student|Employee $patient): int
    {
        return $patient->unreadNotifications()->count()
            + $this->legacyNotificationQuery($patient)->count();
    }

    /**
     * Appointments whose only record of a clinic remark is the rejection_note
     * column, written before notifications were delivered properly.
     */
    private function legacyNotificationQuery(Student|Employee $patient): HasMany
    {
        return $patient->appointments()
            ->whereIn('status', ['rejected', 'rescheduled', 'approved'])
            ->whereNotNull('rejection_note')
            ->where('updated_at', '<', self::LEGACY_NOTIFICATION_CUTOFF);
    }

    /**
     * Display the appointment history page for authenticated students.
     */
    public function apiHistory(Request $request): Response
    {
        $patient = $this->resolvePatient($request);
        $appointments = $patient->appointments()
            ->orderByRaw('COALESCE(scheduled_at, appointment_date) DESC')
            ->limit(100)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => $appointment->id,
                'full_name' => $appointment->full_name,
                'id_number' => $appointment->id_number,
                'scheduled_at' => ($appointment->scheduled_at ?? $appointment->appointment_date)?->format('Y-m-d H:i:s'),
                'reason' => $appointment->reason,
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'rejection_note' => $appointment->rejection_note,
            ])
            ->values();

        return Inertia::render('StudentAppointments/History', [
            'patientType' => $this->patientType($patient),
            'studentName' => $patient->name,
            'studentNumber' => $patient->getKey(),
            'appointments' => $appointments,
            'notificationCount' => $this->notificationCount($patient),
        ]);
    }

    /**
     * Display the appointment scheduling page for authenticated students.
     */
    public function index(Request $request): Response
    {
        $patient = $this->resolvePatient($request);

        $appointments = $patient->appointments()
            ->whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => $appointment->id,
                'full_name' => $appointment->full_name,
                'id_number' => $appointment->id_number,
                'scheduled_at' => $appointment->scheduled_at->format('Y-m-d H:i:s'),
                'reason' => $appointment->reason,
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'rejection_note' => $appointment->rejection_note,
            ])
            ->values();

        // Booked slot times for calendar conflict checks — scoped to current and next 2 months for optimal page payload.
        $bookedWindowStart = Carbon::now()->startOfMonth()->startOfDay();
        $bookedWindowEnd = Carbon::now()->addMonths(2)->endOfMonth()->endOfDay();

        $allBookedTimes = StudentAppointment::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$bookedWindowStart, $bookedWindowEnd])
            ->orderBy('scheduled_at')
            ->pluck('scheduled_at')
            ->map(fn ($dateTime): string => $dateTime->format('Y-m-d H:i:s'))
            ->values();

        return Inertia::render('StudentAppointments/SchedulingScaffold', [
            'patientType' => $this->patientType($patient),
            'studentName' => $patient->name,
            'studentNumber' => $patient->getKey(),
            'appointments' => $appointments,
            'allBookedTimes' => $allBookedTimes,
            'status' => session('status'),
            'notificationCount' => $this->notificationCount($patient),
        ]);
    }

    /**
     * Display the notifications page for authenticated students.
     */
    public function notifications(Request $request): Response
    {
        $patient = $this->resolvePatient($request);

        // Dual read: real notifications, merged with the pre-deploy remarks that
        // only ever existed in the rejection_note column, so no history vanishes
        // on the day this ships.
        $notifications = $this->databaseNotifications($patient)
            ->merge($this->legacyNotifications($patient))
            ->sortByDesc('updated_at')
            ->take(100)
            ->values();

        return Inertia::render('StudentAppointments/Notifications', [
            'patientType' => $this->patientType($patient),
            'studentName' => $patient->name,
            'studentNumber' => $patient->getKey(),
            'notifications' => $notifications,
            'notificationCount' => $this->notificationCount($patient),
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function databaseNotifications(Student|Employee $patient): Collection
    {
        return $patient->notifications()
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn ($notification): array => [
                'id' => $notification->id,
                'legacy' => false,
                'title' => $notification->data['title'] ?? 'Clinic notification',
                'message' => $notification->data['message'] ?? '',
                'scheduled_at' => isset($notification->data['scheduled_at'])
                    ? Carbon::parse($notification->data['scheduled_at'])->format('Y-m-d H:i:s')
                    : null,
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
    private function legacyNotifications(Student|Employee $patient): Collection
    {
        return $this->legacyNotificationQuery($patient)
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                // Prefixed so it can never collide with a notification UUID,
                // and so the front end can tell the two sources apart.
                'id' => 'legacy-'.$appointment->id,
                'legacy' => true,
                'title' => 'Appointment '.$appointment->status,
                'message' => (string) $appointment->rejection_note,
                'scheduled_at' => ($appointment->scheduled_at ?? $appointment->appointment_date)?->format('Y-m-d H:i:s'),
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'read' => false,
                'updated_at' => $appointment->updated_at?->toIso8601String(),
            ]);
    }

    /**
     * Store a newly created appointment for the authenticated patient (student or employee).
     */
    public function store(StoreStudentAppointmentRequest $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $validated = $request->validated();

        $patient->appointments()->create([
            'full_name' => $validated['full_name'] ?? $patient->name,
            'id_number' => $validated['id_number'] ?? $patient->getKey(),
            'scheduled_at' => $validated['scheduled_at'],
            'reason' => $validated['reason'] ?? null,
            'appointment_type' => $validated['appointment_type'],
            'clinic_branch' => $validated['clinic_branch'],
            'type_semester' => $request->semesterKey(),
            'status' => 'pending',
        ]);

        $routeName = $this->patientType($patient).'.appointments.index';

        return redirect()
            ->route($routeName)
            ->with('status', 'Appointment scheduled successfully.');
    }

    /**
     * Dismiss a notification by marking it read.
     *
     * Note what this no longer does: null out rejection_note. That column is
     * the clinic's only record of *why* an appointment was rejected, and
     * dismissing a message in the patient's inbox must not destroy it.
     */
    public function dismissNotification(Request $request, string $notification): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $routeName = $this->patientType($patient).'.appointments.notifications';

        // Legacy rows have nothing to mark read — the column stays, and the
        // entry ages out of the dual-read window on its own.
        if (! str_starts_with($notification, 'legacy-')) {
            $patient->notifications()->whereKey($notification)->firstOrFail()->markAsRead();
        }

        return redirect()
            ->route($routeName)
            ->with('status', 'Notification dismissed.');
    }

    /**
     * Cancel an existing appointment.
     */
    public function cancel(Request $request, StudentAppointment $studentAppointment): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        Gate::forUser($patient)->authorize('cancel', $studentAppointment);

        if ($studentAppointment->status === 'pending') {
            $studentAppointment->delete();
        } else {
            $studentAppointment->update(['status' => 'cancelled']);
        }

        $routeName = $this->patientType($patient).'.appointments.index';

        return redirect()
            ->route($routeName)
            ->with('status', 'Appointment cancelled.');
    }
}

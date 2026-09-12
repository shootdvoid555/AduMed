<?php

namespace App\Http\Controllers\StudentAppointments;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StoreStudentAppointmentRequest;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    private function notificationCount(Student|Employee $patient): int
    {
        return $patient->appointments()
            ->whereIn('status', ['rejected', 'rescheduled'])
            ->whereNotNull('rejection_note')
            ->count();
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

        $notifications = $patient->appointments()
            ->whereIn('status', ['rejected', 'rescheduled', 'approved'])
            ->whereNotNull('rejection_note')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (StudentAppointment $appointment): array => [
                'id' => $appointment->id,
                'scheduled_at' => ($appointment->scheduled_at ?? $appointment->appointment_date)?->format('Y-m-d H:i:s'),
                'appointment_type' => $appointment->appointment_type,
                'clinic_branch' => $appointment->clinic_branch,
                'status' => $appointment->status,
                'rejection_note' => $appointment->rejection_note,
                'updated_at' => $appointment->updated_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('StudentAppointments/Notifications', [
            'patientType' => $this->patientType($patient),
            'studentName' => $patient->name,
            'studentNumber' => $patient->getKey(),
            'notifications' => $notifications,
            'notificationCount' => $notifications->count(),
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

        $routeName = $this->patientType($patient) . '.appointments.index';

        return redirect()
            ->route($routeName)
            ->with('status', 'Appointment scheduled successfully.');
    }

    /**
     * Dismiss a notification by clearing the rejection_note on the appointment.
     */
    public function dismissNotification(Request $request, StudentAppointment $studentAppointment): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        Gate::forUser($patient)->authorize('dismiss', $studentAppointment);

        $studentAppointment->update(['rejection_note' => null]);

        $routeName = $this->patientType($patient) . '.appointments.notifications';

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

        $routeName = $this->patientType($patient) . '.appointments.index';

        return redirect()
            ->route($routeName)
            ->with('status', 'Appointment cancelled.');
    }
}

<?php

namespace App\Http\Controllers\StudentAppointments;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StoreStudentAppointmentRequest;
use App\Models\Student;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentAppointmentController extends Controller
{
    /**
     * Display the appointment history page for authenticated students.
     */
    public function apiHistory(Request $request): Response
    {
        /** @var Student $student */
        $student = $request->user('student');
        $appointments = $student->appointments()
            ->orderByRaw('COALESCE(scheduled_at, appointment_date) DESC')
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
            ])
            ->values();

        return Inertia::render('StudentAppointments/History', [
            'studentName' => $student->name,
            'studentNumber' => $student->student_number,
            'appointments' => $appointments,
        ]);
    }

    /**
     * Display the appointment scheduling page for authenticated students.
     */
    public function index(Request $request): Response
    {
        /** @var Student $student */
        $student = $request->user('student');

        $appointments = $student->appointments()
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
            ])
            ->values();

        // Booked slot times for calendar conflict checks — scoped window only (full-table pluck is very slow).
        $bookedWindowStart = Carbon::now()->subMonths(3)->startOfMonth()->startOfDay();
        $bookedWindowEnd = Carbon::now()->addMonths(12)->endOfMonth()->endOfDay();

        $allBookedTimes = StudentAppointment::query()
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$bookedWindowStart, $bookedWindowEnd])
            ->orderBy('scheduled_at')
            ->pluck('scheduled_at')
            ->map(fn ($dateTime): string => $dateTime->format('Y-m-d H:i:s'))
            ->values();

        return Inertia::render('StudentAppointments/SchedulingScaffold', [
            'studentName' => $student->name,
            'studentNumber' => $student->student_number,
            'appointments' => $appointments,
            'allBookedTimes' => $allBookedTimes,
            'status' => session('status'),
        ]);
    }

    /**
     * Store a newly created student appointment.
     */
    public function store(StoreStudentAppointmentRequest $request): RedirectResponse
    {
        /** @var Student $student */
        $student = $request->user('student');

        $validated = $request->validated();

        $student->appointments()->create([
            'full_name' => $student->name,
            'id_number' => $student->student_number,
            'scheduled_at' => $validated['scheduled_at'],
            'reason' => $validated['reason'] ?? null,
            'appointment_type' => $validated['appointment_type'],
            'clinic_branch' => $validated['clinic_branch'],
            'type_semester' => $request->semesterKey(),
            'status' => 'pending',
        ]);

        return redirect()
            ->route('student.appointments.index')
            ->with('status', 'Appointment scheduled successfully.');
    }

    /**
     * Cancel an existing student appointment.
     */
    public function cancel(Request $request, StudentAppointment $studentAppointment): RedirectResponse
    {
        /** @var Student $student */
        $student = $request->user('student');

        abort_unless($studentAppointment->student_number === $student->student_number, 403);

        $studentAppointment->update(['status' => 'cancelled']);

        return redirect()
            ->route('student.appointments.history')
            ->with('status', 'Appointment cancelled.');
    }
}

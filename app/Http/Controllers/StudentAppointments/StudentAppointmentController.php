<?php

namespace App\Http\Controllers\StudentAppointments;

use App\Exceptions\SlotUnavailableException;
use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StoreStudentAppointmentRequest;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StudentAppointmentController extends Controller
{
    use ResolvesPatient;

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
            ->map(fn (StudentAppointment $appointment): array => $this->appointmentPayload($appointment))
            ->values();

        return Inertia::render('StudentAppointments/History', [
            ...$this->patientProps($patient),
            'appointments' => $appointments,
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
            ->map(fn (StudentAppointment $appointment): array => $this->appointmentPayload($appointment))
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
            ...$this->patientProps($patient),
            'appointments' => $appointments,
            'allBookedTimes' => $allBookedTimes,
            'status' => session('status'),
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
            ...$this->patientProps($patient),
            'notifications' => $notifications,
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

    /**
     * Take the slot the clinic offered.
     *
     * The offered slot has been held since the offer was made, so this should
     * normally succeed — but it is re-checked under a transaction anyway,
     * because an offer that has just expired releases its hold and the slot
     * can be gone by the time the patient taps Accept.
     */
    public function acceptReschedule(Request $request, StudentAppointment $studentAppointment): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        Gate::forUser($patient)->authorize('respondToOffer', $studentAppointment);

        $routeName = $this->patientType($patient).'.home';

        if (! $studentAppointment->hasOutstandingOffer()) {
            return redirect()
                ->route($routeName)
                ->with('status', 'That reschedule offer is no longer available. Please book a new appointment.');
        }

        $proposed = $studentAppointment->proposed_scheduled_at;

        try {
            DB::transaction(function () use ($studentAppointment, $proposed): void {
                if (StudentAppointment::slotIsTaken($proposed, $studentAppointment->id)) {
                    throw new SlotUnavailableException;
                }

                $studentAppointment->update([
                    'scheduled_at' => $proposed,
                    'status' => 'approved',
                    'proposed_scheduled_at' => null,
                    'reschedule_offer_expires_at' => null,
                    // The reminder belongs to the old date; let it send again.
                    'reminder_sent_at' => null,
                ]);
            });
        } catch (SlotUnavailableException) {
            return redirect()
                ->route($routeName)
                ->with('status', 'That slot was taken before you accepted. Please book a new appointment.');
        }

        return redirect()
            ->route($routeName)
            ->with('status', 'Your new appointment time is confirmed.');
    }

    /**
     * Turn down the offered slot.
     *
     * Declining closes the request: the patient books afresh rather than the
     * clinic offering slot after slot, so the held slot goes back to the pool
     * immediately.
     */
    public function declineReschedule(Request $request, StudentAppointment $studentAppointment): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        Gate::forUser($patient)->authorize('respondToOffer', $studentAppointment);

        $routeName = $this->patientType($patient).'.home';

        if (! $studentAppointment->hasOutstandingOffer()) {
            return redirect()
                ->route($routeName)
                ->with('status', 'That reschedule offer is no longer available.');
        }

        $studentAppointment->update([
            'status' => 'cancelled',
            'proposed_scheduled_at' => null,
            'reschedule_offer_expires_at' => null,
        ]);

        return redirect()
            ->route($routeName)
            ->with('status', 'Offer declined. You can book another appointment whenever you are ready.');
    }
}

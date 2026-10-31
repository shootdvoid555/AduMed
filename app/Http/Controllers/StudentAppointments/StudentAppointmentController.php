<?php

namespace App\Http\Controllers\StudentAppointments;

use App\Exceptions\DuplicateAppointmentException;
use App\Exceptions\SlotUnavailableException;
use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StoreStudentAppointmentRequest;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\StudentAppointment;
use App\Services\Audit\Audit;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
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

        $clinicBranches = Clinic::query()
            ->where('is_active', true)
            ->where('accepts_appointments', true)
            ->orderBy('name')
            ->get(['name', 'services']);

        // Slots are exclusive per branch, so the booked times are keyed by branch.
        $allBookedTimes = $clinicBranches
            ->mapWithKeys(fn (Clinic $clinic): array => [
                $clinic->name => StudentAppointment::occupiedTimesBetween($bookedWindowStart, $bookedWindowEnd, $clinic->name),
            ]);

        return Inertia::render('StudentAppointments/SchedulingScaffold', [
            ...$this->patientProps($patient),
            'appointments' => $appointments,
            'allBookedTimes' => $allBookedTimes,
            'bookingHorizonDays' => config('clinic.booking_horizon_days'),
            'clinicBranches' => $clinicBranches
                ->map(fn (Clinic $clinic): array => [
                    'name' => $clinic->name,
                    'services' => $clinic->services ?? [],
                ])
                ->values(),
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

        DB::transaction(function () use ($patient, $validated, $request): void {
            // Lock the patient's own row so two concurrent General bookings by
            // the same patient run one after the other: the second re-counts
            // after the first commits, which the request's check alone can't do.
            $patient->newQuery()->whereKey($patient->getKey())->lockForUpdate()->first();

            if ($validated['appointment_type'] === 'General' && StudentAppointment::pendingGeneralLimitReached($patient)) {
                throw ValidationException::withMessages([
                    'appointment_type' => StoreStudentAppointmentRequest::pendingGeneralLimitMessage(),
                ]);
            }

            $patient->appointments()->create([
                // Always the signed-in patient: staff read these on the schedule, so
                // a client-sent name or number would let a patient pose as someone else.
                'full_name' => $patient->name,
                'id_number' => $patient->getKey(),
                'scheduled_at' => $validated['scheduled_at'],
                'reason' => $validated['reason'] ?? null,
                'appointment_type' => $validated['appointment_type'],
                'source' => StudentAppointment::SOURCE_ONLINE,
                'clinic_branch' => $validated['clinic_branch'],
                'type_semester' => $request->semesterKey(),
                'status' => 'pending',
            ]);
        });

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

        $old = $studentAppointment->status;

        // A visit that is over (or was never going ahead) is history, not
        // something to cancel; overwriting it would erase that record.
        if (! in_array($old, StudentAppointment::CANCELLABLE_STATUSES, true)) {
            return redirect()
                ->route($this->patientType($patient).'.appointments.index')
                ->with('status', 'This appointment can no longer be cancelled.');
        }

        if ($old === 'pending') {
            $studentAppointment->delete();
            Audit::record(AuditLog::APPOINTMENT_CANCELLED, $studentAppointment, ['status' => [$old, 'cancelled'], 'by' => 'patient', 'deleted' => true]);
        } else {
            $studentAppointment->update(['status' => 'cancelled']);
            Audit::record(AuditLog::APPOINTMENT_CANCELLED, $studentAppointment, ['status' => [$old, 'cancelled'], 'by' => 'patient']);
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
                if (StudentAppointment::slotIsTaken($proposed, $studentAppointment->clinic_branch, $studentAppointment->id)) {
                    throw new SlotUnavailableException;
                }

                // Accepting moves this row out of 'rescheduled' and back under
                // the one-per-type-per-semester rule, so check before writing.
                if ($studentAppointment->hasConflictingActiveAppointment()) {
                    throw new DuplicateAppointmentException;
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
        } catch (DuplicateAppointmentException) {
            return redirect()
                ->route($routeName)
                ->with('status', 'You already have another appointment of this type this semester. Cancel it first, then book the new time.');
        } catch (QueryException $e) {
            // Backstop for any uniqueness rule we have not enumerated: the
            // patient sees a readable message instead of a white 500.
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            // Postgres's unique-violation detail text includes the colliding
            // column values, so only the SQLSTATE code is logged here.
            Log::warning('Reschedule acceptance hit a unique violation.', [
                'appointment_id' => $studentAppointment->id,
                'proposed_scheduled_at' => $proposed?->toIso8601String(),
                'sql_state' => $e->errorInfo[0] ?? $e->getCode(),
            ]);

            return redirect()
                ->route($routeName)
                ->with('status', 'That slot was taken before you accepted. Please book a new appointment.');
        }

        return redirect()
            ->route($routeName)
            ->with('status', 'Your new appointment time is confirmed.');
    }

    /**
     * Whether a query failure was a unique-index collision.
     *
     * 23505 is Postgres; SQLite reports the generic 23000 for the same thing.
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23505', '23000'], true);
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

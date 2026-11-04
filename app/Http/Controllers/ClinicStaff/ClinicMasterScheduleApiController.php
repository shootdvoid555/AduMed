<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Jobs\NotifySlotClosureCancellationsJob;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicAvailability;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Services\Rbac\PermissionResolver;
use App\Support\ClinicScheduleSnapshot;
use App\Support\ClinicTrafficStatusSnapshot;
use App\Services\Audit\Audit;
use App\Support\Rbac\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ClinicMasterScheduleApiController extends Controller
{
    public function __construct(private readonly PermissionResolver $permissions)
    {
    }

    /**
     * The branch this request should act on. Any staff member — branch-scoped
     * or global-access — who holds CLINIC_MASTER_SCHEDULE_BRANCH_FILTER (via
     * their role default or a per-staff override) may toggle to any branch
     * via `?branch=` (or the `clinic_branch` payload field); without it, they
     * are always locked to their own branch (null = all branches, for
     * global-access staff), and the branch/clinic_branch input is ignored so
     * the filter can't be driven by a hand-crafted request either.
     *
     * Students/employees booking appointments hit this same resolver via the
     * shared clinic.availabilities.index route, but they have no clinicStaff
     * record and are not subject to a "locked to own branch" concept at all —
     * the permission gate above is staff-only, so it must never be applied to
     * them. They simply get whatever satellite they asked to view.
     */
    private function resolveBranchContext(Request $request): ?string
    {
        $staff = $request->user()?->clinicStaff;

        if (! $staff) {
            if ($request->has('branch') || $request->has('clinic_branch')) {
                return $request->query('branch') ?: $request->input('clinic_branch') ?: null;
            }

            return null;
        }

        $ownBranch = $staff->clinic_branch;

        if (! $this->permissions->has($staff, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER)) {
            return $ownBranch;
        }

        if ($request->has('branch') || $request->has('clinic_branch')) {
            return $request->query('branch') ?: $request->input('clinic_branch') ?: null;
        }

        return $ownBranch;
    }

    /**
     * The branch an availability write should change. resolveBranchContext()
     * answers what staff may *see*; this answers what they may *change*.
     *
     * Global staff keep exactly their view branch, including null (all
     * branches). Branch-scoped staff always get a concrete branch: their own
     * unless they name another, which needs the cross-branch management
     * permission (403 without it) and an active clinic (422 otherwise).
     * A missing or empty branch falls back to their own, never to null.
     */
    private function resolveWriteBranch(Request $request): ?string
    {
        $staff = $request->user()?->clinicStaff;

        abort_unless($staff, 403);

        if ($staff->isGlobal()) {
            return $this->resolveBranchContext($request);
        }

        $requested = $request->query('branch') ?: $request->input('clinic_branch') ?: null;

        if ($requested === null || $requested === $staff->clinic_branch) {
            return $staff->clinic_branch;
        }

        abort_unless(is_string($requested) && $this->permissions->canManageBranch($staff, $requested), 403, 'You can only manage your own branch\'s schedule.');
        abort_unless(Clinic::query()->where('is_active', true)->where('name', $requested)->exists(), 422, 'Unknown clinic branch.');

        return $requested;
    }

    public function updateStatus(Request $request, StudentAppointment $studentAppointment)
    {
        Gate::forUser($request->user())->authorize('manage', $studentAppointment);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:approved,completed,missed'],
        ]);

        // Check and write under a row lock so two providers acting on the same
        // appointment can't both pass the transition check.
        $studentAppointment = DB::transaction(function () use ($request, $studentAppointment, $validated) {
            $locked = StudentAppointment::query()->lockForUpdate()->findOrFail($studentAppointment->id);
            $old = $locked->status;

            if (! StudentAppointment::canTransition($old, $validated['status'])) {
                abort(409, "Appointment cannot move from {$old} to {$validated['status']}.");
            }

            if ($validated['status'] === 'completed') {
                $locked->markCompleted($request->user()?->clinicStaff);
            } else {
                $locked->update(['status' => $validated['status']]);
                Audit::record(AuditLog::APPOINTMENT_STATUS_CHANGED, $locked, ['status' => [$old, $validated['status']]]);
            }

            return $locked;
        });

        return response()->json(['ok' => true, 'status' => $studentAppointment->status]);
    }

    public function approve(Request $request, StudentAppointment $studentAppointment)
    {
        Gate::forUser($request->user())->authorize('manage', $studentAppointment);

        // Allow idempotent approve: if already approved return success.
        if ($studentAppointment->status === 'approved') {
            return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
        }

        // Only pending appointments may be approved.
        if ($studentAppointment->status !== 'pending') {
            abort(409, 'Appointment is not in a pending state.');
        }

        $old = $studentAppointment->status;
        $studentAppointment->status = 'approved';
        $studentAppointment->approved_by = $request->user()?->clinicStaff?->id;
        $studentAppointment->rejection_note = 'Your appointment has been approved by clinic staff.';
        $studentAppointment->save();

        Audit::record(AuditLog::APPOINTMENT_APPROVED, $studentAppointment, ['status' => [$old, 'approved']]);

        $this->notifyPatient($studentAppointment, 'approved');

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    public function reject(Request $request, StudentAppointment $studentAppointment)
    {
        Gate::forUser($request->user())->authorize('manage', $studentAppointment);

        $data = $request->validate([
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);

        // If already rejected, update the rejection note and return success (idempotent).
        if ($studentAppointment->status === 'rejected') {
            $studentAppointment->rejection_note = $data['remark'] ?? $studentAppointment->rejection_note;
            $studentAppointment->save();

            return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
        }

        // Only pending appointments may be rejected.
        if ($studentAppointment->status !== 'pending') {
            abort(409, 'Appointment is not in a pending state.');
        }

        $old = $studentAppointment->status;
        $studentAppointment->status = 'rejected';
        $studentAppointment->rejected_by = $request->user()?->clinicStaff?->id;
        $studentAppointment->rejection_note = $data['remark'] ?? null;
        $studentAppointment->save();

        Audit::record(AuditLog::APPOINTMENT_REJECTED, $studentAppointment, ['status' => [$old, 'rejected'], 'rejection_note' => 'changed']);

        $this->notifyPatient($studentAppointment, 'rejected', $data['remark'] ?? null);

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    public function reschedule(Request $request, StudentAppointment $studentAppointment)
    {
        Gate::forUser($request->user())->authorize('manage', $studentAppointment);

        $data = $request->validate([
            'remark' => ['nullable', 'string', 'max:1000'],
            // The replacement slot is the point of the action now: staff name a
            // time they can actually honour rather than telling the patient to
            // go and find one, so this is required.
            'proposed_scheduled_at' => ['required', 'date', 'after:now'],
        ]);

        // Only pending appointments may be rescheduled. Re-offering after a
        // decline is not a thing: declining cancels, and the patient rebooks.
        if ($studentAppointment->status !== 'pending') {
            abort(409, 'Appointment is not in a pending state.');
        }

        $proposed = Carbon::parse($data['proposed_scheduled_at']);

        if (! $this->slotIsOpen($proposed, $studentAppointment->clinic_branch)) {
            abort(422, 'That slot is not open on the clinic calendar.');
        }

        // Taken-check and write in one transaction: two operators working the
        // same pending queue could otherwise offer one slot to two patients.
        DB::transaction(function () use ($request, $studentAppointment, $proposed, $data) {
            if (StudentAppointment::slotIsTaken($proposed, $studentAppointment->clinic_branch, $studentAppointment->id)) {
                abort(422, 'That slot has just been taken. Pick another one.');
            }

            $old = $studentAppointment->status;
            $studentAppointment->status = 'rescheduled';
            $studentAppointment->rescheduled_by = $request->user()?->clinicStaff?->id;
            $studentAppointment->proposed_scheduled_at = $proposed;
            // Never outlive the slot it is holding — an offer for Tuesday is
            // worthless on Wednesday, and the hold would strand the slot.
            $studentAppointment->reschedule_offer_expires_at = now()
                ->addDays((int) config('clinic.reschedule_offer_days'))
                ->min($proposed);
            $studentAppointment->rejection_note = $data['remark'] ?? null;
            $studentAppointment->save();

            Audit::record(AuditLog::APPOINTMENT_RESCHEDULED, $studentAppointment, [
                'status' => [$old, 'rescheduled'],
                'proposed_scheduled_at' => [null, $proposed->toDateTimeString()],
            ]);
        });

        $this->notifyPatient($studentAppointment, 'rescheduled', $data['remark'] ?? null);

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    /**
     * Whether the clinic calendar actually has $when marked open.
     *
     * Staff may only offer slots they have opened; without this the reschedule
     * picker could propose a day the clinic is closed.
     */
    private function slotIsOpen(Carbon $when, ?string $branch = null): bool
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return true;
        }

        $availability = ClinicAvailability::query()
            ->forBranch($branch)
            ->whereDate('date', $when->toDateString())
            ->first();

        return (bool) $availability?->is_open
            && is_array($availability->slots)
            && array_key_exists($when->format('H:i'), $availability->slots);
    }

    /**
     * Tell the patient their appointment changed.
     *
     * Called only on the branches that actually transition the appointment —
     * never on the idempotent early returns above, so a staff double-click
     * cannot send the same patient two texts.
     *
     * Sent now rather than queued: the queue only drains when the GitHub
     * Actions cron pinger hits /internal/run-scheduled-tasks (every ~10
     * minutes, plus GitHub's own scheduling jitter), so a queued email could
     * otherwise sit for 10-20+ minutes before going out. Mirrors the same
     * notifyNow() choice already made in NotifySlotClosureCancellationsJob.
     */
    private function notifyPatient(StudentAppointment $appointment, string $status, ?string $remark = null): void
    {
        // By now the transition is already saved. Delivery runs inline, so a
        // mail provider failure would otherwise surface as a 500 for an
        // action that did succeed. Report it and let the request finish.
        try {
            $appointment->patient()?->notifyNow(
                new AppointmentStatusChangedNotification($appointment, $status, $remark)
            );
        } catch (Throwable $e) {
            // Name the appointment and the transition: the exception alone
            // (typically a Resend error) does not say which patient
            // missed their message or why the approval looked like a failure.
            Log::error('Appointment status notification failed after the status was saved.', [
                'appointment_id' => $appointment->id,
                'status' => $status,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            report($e);
        }
    }

    public function indexAvailabilities(Request $request)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json([]);
        }

        $start = $request->query('start');
        $end = $request->query('end');
        $branch = $this->resolveBranchContext($request);

        $query = ClinicAvailability::query()->forBranch($branch);
        if ($start) {
            $query->where('date', '>=', Carbon::parse($start)->toDateString());
        }
        if ($end) {
            $query->where('date', '<=', Carbon::parse($end)->toDateString());
        }

        // keyBy keeps the last row per day: global (branch-less) rows sort first,
        // so a branch's own row wins — the same precedence booking enforces in
        // ClinicAvailability::isSlotBookable().
        $availabilities = $query->orderBy('date')->orderByRaw('clinic_branch IS NOT NULL')->orderBy('id')
            ->get()->keyBy(fn ($a) => $a->date->toDateString());

        // Aggregate booking counts in SQL (avoids loading every row into PHP — major perf win).
        $bookings = $this->bookingCountsByDateAndSlot($start, $end, $branch);

        $result = [];
        $slotKeys = config('clinic.slots');

        $startDate = $start ? Carbon::parse($start)->startOfDay() : Carbon::today()->startOfDay();
        $endDate = $end ? Carbon::parse($end)->endOfDay() : (clone $startDate)->addDays(41)->endOfDay();

        for ($dt = $startDate->copy(); $dt->lte($endDate); $dt->addDay()) {
            $dateKey = $dt->toDateString();
            $availability = $availabilities->get($dateKey);

            $slots = [];
            foreach ($slotKeys as $slot) {
                $isOpen = $availability && is_array($availability->slots) && array_key_exists($slot, $availability->slots);
                $slots[$slot] = [
                    'open' => $isOpen,
                    'booked' => $bookings[$dateKey][$slot] ?? 0,
                ];
            }

            $result[] = [
                'date' => $dateKey,
                'is_open' => $availability?->is_open ?? false,
                'slots' => $slots,
                'reason' => $availability?->reason,
                'id' => $availability?->id,
            ];
        }

        return response()->json($result);
    }

    /**
     * How many appointments occupy each slot, as staff should see it.
     *
     * Two passes, because a slot is occupied two different ways: by a booked
     * appointment sitting on scheduled_at, and by an outstanding reschedule
     * offer holding proposed_scheduled_at. Counting only the first was why a
     * "rescheduled" row kept its old slot looking full while the slot it had
     * actually been offered still read as free.
     *
     * @return array<string, array<string, int>> [ 'Y-m-d' => [ 'H:i' => count ] ]
     */
    private function bookingCountsByDateAndSlot(?string $start, ?string $end, ?string $branch = null): array
    {
        $booked = StudentAppointment::query()
            ->when($branch !== null, fn (Builder $q) => $q->where('clinic_branch', $branch))
            ->whereNotIn('status', StudentAppointment::SLOT_RELEASING_STATUSES);

        $held = StudentAppointment::query()
            ->when($branch !== null, fn (Builder $q) => $q->where('clinic_branch', $branch))
            ->withOutstandingOffer();

        $counts = [];

        foreach ([['scheduled_at', $booked], ['proposed_scheduled_at', $held]] as [$column, $query]) {
            foreach ($this->countsForColumn($query, $column, $start, $end) as $date => $slots) {
                foreach ($slots as $time => $count) {
                    $counts[$date][$time] = ($counts[$date][$time] ?? 0) + $count;
                }
            }
        }

        return $counts;
    }

    /**
     * Group $query by the date and HH:MM of $column.
     *
     * @return array<string, array<string, int>>
     */
    private function countsForColumn(Builder $query, string $column, ?string $start, ?string $end): array
    {
        if ($start) {
            $query->where($column, '>=', Carbon::parse($start)->startOfDay());
        }
        if ($end) {
            $query->where($column, '<=', Carbon::parse($end)->endOfDay());
        }

        $table = (new StudentAppointment)->getTable();
        $qualified = "{$table}.{$column}";
        $driver = DB::connection()->getDriverName();

        [$dateExpr, $timeExpr] = match (true) {
            $driver === 'pgsql' => ["{$qualified}::date", "to_char({$qualified}, 'HH24:MI')"],
            in_array($driver, ['mysql', 'mariadb'], true) => ["DATE({$qualified})", "TIME_FORMAT({$qualified}, '%H:%i')"],
            default => ["date({$qualified})", "strftime('%H:%M', {$qualified})"],
        };

        $selectDate = $driver === 'pgsql' ? "{$dateExpr}::text" : $dateExpr;

        $rows = $query
            ->selectRaw("{$selectDate} as booking_date")
            ->selectRaw("{$timeExpr} as booking_time")
            ->selectRaw('COUNT(*) as c')
            ->groupByRaw("{$dateExpr}, {$timeExpr}")
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $d = $row->booking_date;
            if ($d instanceof \DateTimeInterface) {
                $d = $d->format('Y-m-d');
            }
            if ($d === null || $row->booking_time === null) {
                continue;
            }
            $counts[$d][$row->booking_time] = (int) $row->c;
        }

        return $counts;
    }

    public function storeAvailability(Request $request)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json([
                'ok' => false,
                'message' => 'Availability calendar table is not migrated yet.',
            ], 503);
        }

        $data = $request->validate([
            'date' => ['required', 'date'],
            'is_open' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $date = Carbon::parse($data['date'])->toDateString();
        $isOpen = (bool) $data['is_open'];
        $branch = $this->resolveWriteBranch($request);

        if ($isOpen && $branch === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Select a Clinic Satellite before opening slots.',
            ], 422);
        }

        $slotsPayload = $request->input('slots');
        // Normalize slots: expect array of times like ['09:00','11:00']
        $slotsMap = null;
        if (is_array($slotsPayload)) {
            $slotsMap = array_fill_keys($slotsPayload, true);
        }

        $availability = ClinicAvailability::firstOrNew(['date' => $date, 'clinic_branch' => $branch]);
        $availability->is_open = $isOpen;
        $availability->slots = $slotsMap;
        $availability->reason = $data['reason'] ?? null;
        $availability->staff_id = $request->user()?->id ?? null;
        $availability->save();

        return response()->json(['ok' => true, 'availability' => $availability]);
    }

    public function storeAvailabilityBulk(Request $request)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json([
                'ok' => false,
                'message' => 'Availability calendar table is not migrated yet.',
            ], 503);
        }

        $data = $request->validate([
            'updates' => ['required', 'array', 'min:1'],
            'updates.*.date' => ['required', 'date'],
            'updates.*.is_open' => ['required', 'boolean'],
            'updates.*.reason' => ['nullable', 'string', 'max:255'],
            'updates.*.slots' => ['nullable', 'array'],
            'updates.*.slots.*' => ['string', 'max:5'],
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);

        $remark = $data['remark'] ?? null;
        $closureNote = $remark ?? 'Appointment slot was closed by clinic staff.';
        $branch = $this->resolveWriteBranch($request);

        if ($branch === null && collect($data['updates'])->contains(fn ($row) => (bool) $row['is_open'])) {
            return response()->json([
                'ok' => false,
                'message' => 'Select a Clinic Satellite before opening slots.',
            ], 422);
        }

        $cancelledIds = [];

        DB::transaction(function () use ($request, $data, $closureNote, $branch, &$cancelledIds) {
            foreach ($data['updates'] as $row) {
                $date = Carbon::parse($row['date'])->toDateString();
                $isOpen = (bool) $row['is_open'];
                $newSlots = $row['slots'] ?? [];
                $slotsMap = is_array($newSlots) ? array_fill_keys($newSlots, true) : null;

                $availability = ClinicAvailability::firstOrNew(['date' => $date, 'clinic_branch' => $branch]);

                // Determine which slots are being closed (were open, now absent).
                $previousSlots = is_array($availability->slots) ? array_keys($availability->slots) : [];
                $closedSlots = array_diff($previousSlots, $newSlots);

                // Reject any pending appointments that fall in the closed slots, scoped
                // to this branch's own bookings (branch-less/global edits reach everyone).
                foreach ($closedSlots as $slotTime) {
                    [$hour, $minute] = explode(':', $slotTime);

                    $affected = StudentAppointment::query()
                        ->where('status', 'pending')
                        ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
                        ->whereDate('scheduled_at', $date)
                        ->whereTime('scheduled_at', Carbon::createFromTime((int) $hour, (int) $minute)->toTimeString());

                    // Collect the ids before the mass update so the patients can
                    // be notified, without giving up the update()'s whole point
                    // of never loading the rows themselves.
                    $cancelledIds = array_merge($cancelledIds, (clone $affected)->pluck('id')->all());

                    // The staff member who closed the slot caused these
                    // rejections, so they are recorded as the rejecting account.
                    $affected->update([
                        'status' => 'rejected',
                        // A bulk update skips the model's 'encrypted' cast, so
                        // encrypt here: stored plain, the note could not be read back.
                        'rejection_note' => Crypt::encryptString($closureNote),
                        'rejected_by' => $request->user()?->clinicStaff?->id,
                    ]);
                }

                $availability->is_open = $isOpen;
                $availability->slots = $slotsMap;
                $availability->reason = $row['reason'] ?? null;
                $availability->staff_id = $request->user()?->id ?? null;
                $availability->save();
            }
        });

        // Dispatched after the commit, not inside it: queue.after_commit is
        // false, so a job queued mid-transaction can start before the rows it
        // reads are visible.
        if ($cancelledIds !== []) {
            NotifySlotClosureCancellationsJob::dispatch($cancelledIds, $closureNote);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Lightweight JSON for the master schedule sidebar + metrics (polling / post-action refresh).
     */
    public function scheduleSnapshot(Request $request)
    {
        return response()->json(ClinicScheduleSnapshot::build($this->resolveBranchContext($request)));
    }

    /**
     * Polling counterpart to the traffic-status card shown on the master
     * schedule page's initial load — same branch resolution, same
     * view/manage rules, so a poll tick can never show a staff member data
     * they couldn't already see on page load.
     */
    public function trafficStatusSnapshot(Request $request)
    {
        $staff = $request->user()?->clinicStaff;

        return response()->json([
            'trafficStatus' => ClinicTrafficStatusSnapshot::build($staff, $this->resolveBranchContext($request)),
        ]);
    }

    public function destroyAvailability(Request $request, ClinicAvailability $clinicAvailability)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json(['ok' => false, 'message' => 'Availability calendar table is not migrated yet.'], 503);
        }

        abort_unless(
            $this->permissions->canManageBranch($request->user()?->clinicStaff, $clinicAvailability->clinic_branch),
            403,
            'You can only manage your own branch\'s schedule.',
        );

        $clinicAvailability->delete();

        return response()->json(['ok' => true]);
    }
}

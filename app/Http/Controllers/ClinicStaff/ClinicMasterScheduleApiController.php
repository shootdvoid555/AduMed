<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Jobs\NotifySlotClosureCancellationsJob;
use App\Models\ClinicAvailability;
use App\Models\StudentAppointment;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Support\ClinicScheduleSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class ClinicMasterScheduleApiController extends Controller
{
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

        $studentAppointment->status = 'approved';
        $studentAppointment->rejection_note = 'Your appointment has been approved by clinic staff.';
        $studentAppointment->save();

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

        $studentAppointment->status = 'rejected';
        $studentAppointment->rejection_note = $data['remark'] ?? null;
        $studentAppointment->save();

        $this->notifyPatient($studentAppointment, 'rejected', $data['remark'] ?? null);

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    public function reschedule(Request $request, StudentAppointment $studentAppointment)
    {
        Gate::forUser($request->user())->authorize('manage', $studentAppointment);

        $data = $request->validate([
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);

        // Idempotent: if already rescheduled, update the note and return success.
        if ($studentAppointment->status === 'rescheduled') {
            $studentAppointment->rejection_note = $data['remark'] ?? $studentAppointment->rejection_note;
            $studentAppointment->save();

            return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
        }

        // Only pending appointments may be rescheduled.
        if ($studentAppointment->status !== 'pending') {
            abort(409, 'Appointment is not in a pending state.');
        }

        $studentAppointment->status = 'rescheduled';
        $studentAppointment->rejection_note = $data['remark'] ?? null;
        $studentAppointment->save();

        $this->notifyPatient($studentAppointment, 'rescheduled', $data['remark'] ?? null);

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    /**
     * Tell the patient their appointment changed.
     *
     * Called only on the branches that actually transition the appointment —
     * never on the idempotent early returns above, so a staff double-click
     * cannot send the same patient two texts.
     */
    private function notifyPatient(StudentAppointment $appointment, string $status, ?string $remark = null): void
    {
        $appointment->patient()?->notify(
            new AppointmentStatusChangedNotification($appointment, $status, $remark)
        );
    }

    public function indexAvailabilities(Request $request)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json([]);
        }

        $start = $request->query('start');
        $end = $request->query('end');

        $query = ClinicAvailability::query();
        if ($start) {
            $query->where('date', '>=', Carbon::parse($start)->toDateString());
        }
        if ($end) {
            $query->where('date', '<=', Carbon::parse($end)->toDateString());
        }

        $availabilities = $query->orderBy('date')->get()->keyBy(fn ($a) => $a->date->toDateString());

        // Aggregate booking counts in SQL (avoids loading every row into PHP — major perf win).
        $bookings = $this->bookingCountsByDateAndSlot($start, $end);

        $result = [];
        $slotKeys = ['09:00', '11:00', '13:00', '15:00'];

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
     * @return array<string, array<string, int>> [ 'Y-m-d' => [ 'H:i' => count ] ]
     */
    private function bookingCountsByDateAndSlot(?string $start, ?string $end): array
    {
        $base = StudentAppointment::query()->where('status', '!=', 'cancelled');
        if ($start) {
            $base->where('scheduled_at', '>=', Carbon::parse($start)->startOfDay());
        }
        if ($end) {
            $base->where('scheduled_at', '<=', Carbon::parse($end)->endOfDay());
        }

        $table = (new StudentAppointment)->getTable();
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            $rows = (clone $base)
                ->selectRaw("{$table}.scheduled_at::date::text as booking_date")
                ->selectRaw("to_char({$table}.scheduled_at, 'HH24:MI') as booking_time")
                ->selectRaw('COUNT(*) as c')
                ->groupByRaw("{$table}.scheduled_at::date, to_char({$table}.scheduled_at, 'HH24:MI')")
                ->get();
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = (clone $base)
                ->selectRaw("DATE({$table}.scheduled_at) as booking_date")
                ->selectRaw("TIME_FORMAT({$table}.scheduled_at, '%H:%i') as booking_time")
                ->selectRaw('COUNT(*) as c')
                ->groupByRaw("DATE({$table}.scheduled_at), TIME_FORMAT({$table}.scheduled_at, '%H:%i')")
                ->get();
        } else {
            $rows = (clone $base)
                ->selectRaw("date({$table}.scheduled_at) as booking_date")
                ->selectRaw("strftime('%H:%M', {$table}.scheduled_at) as booking_time")
                ->selectRaw('COUNT(*) as c')
                ->groupByRaw("date({$table}.scheduled_at), strftime('%H:%M', {$table}.scheduled_at)")
                ->get();
        }

        $bookings = [];
        foreach ($rows as $row) {
            $d = $row->booking_date;
            if ($d instanceof \DateTimeInterface) {
                $d = $d->format('Y-m-d');
            }
            $t = $row->booking_time;
            if (! isset($bookings[$d])) {
                $bookings[$d] = [];
            }
            $bookings[$d][$t] = (int) $row->c;
        }

        return $bookings;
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

        $slotsPayload = $request->input('slots');
        // Normalize slots: expect array of times like ['09:00','11:00']
        $slotsMap = null;
        if (is_array($slotsPayload)) {
            $slotsMap = array_fill_keys($slotsPayload, true);
        }

        $availability = ClinicAvailability::firstOrNew(['date' => $date]);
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

        $cancelledIds = [];

        DB::transaction(function () use ($request, $data, $closureNote, &$cancelledIds) {
            foreach ($data['updates'] as $row) {
                $date = Carbon::parse($row['date'])->toDateString();
                $isOpen = (bool) $row['is_open'];
                $newSlots = $row['slots'] ?? [];
                $slotsMap = is_array($newSlots) ? array_fill_keys($newSlots, true) : null;

                $availability = ClinicAvailability::firstOrNew(['date' => $date]);

                // Determine which slots are being closed (were open, now absent).
                $previousSlots = is_array($availability->slots) ? array_keys($availability->slots) : [];
                $closedSlots = array_diff($previousSlots, $newSlots);

                // Reject any pending appointments that fall in the closed slots.
                foreach ($closedSlots as $slotTime) {
                    [$hour, $minute] = explode(':', $slotTime);

                    $affected = StudentAppointment::query()
                        ->where('status', 'pending')
                        ->whereDate('scheduled_at', $date)
                        ->whereTime('scheduled_at', Carbon::createFromTime((int) $hour, (int) $minute)->toTimeString());

                    // Collect the ids before the mass update so the patients can
                    // be notified, without giving up the update()'s whole point
                    // of never loading the rows themselves.
                    $cancelledIds = array_merge($cancelledIds, (clone $affected)->pluck('id')->all());

                    $affected->update(['status' => 'rejected', 'rejection_note' => $closureNote]);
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
        return response()->json(ClinicScheduleSnapshot::build());
    }

    public function destroyAvailability(Request $request, ClinicAvailability $clinicAvailability)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json(['ok' => false, 'message' => 'Availability calendar table is not migrated yet.'], 503);
        }

        $clinicAvailability->delete();

        return response()->json(['ok' => true]);
    }
}

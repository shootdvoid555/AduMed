<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\ClinicAvailability;
use App\Models\StudentAppointment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class ClinicMasterScheduleApiController extends Controller
{
    public function approve(Request $request, StudentAppointment $studentAppointment)
    {
        // Allow idempotent approve: if already approved return success.
        if ($studentAppointment->status === 'approved') {
            return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
        }

        // Only pending appointments may be approved.
        if ($studentAppointment->status !== 'pending') {
            abort(409, 'Appointment is not in a pending state.');
        }

        $studentAppointment->status = 'approved';
        $studentAppointment->rejection_note = null;
        $studentAppointment->save();

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    public function reject(Request $request, StudentAppointment $studentAppointment)
    {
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

        return response()->json(['ok' => true, 'appointment' => $studentAppointment]);
    }

    public function indexAvailabilities(Request $request)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json([]);
        }

        $start = $request->query('start');
        $end = $request->query('end');

        $query = ClinicAvailability::query();
        if ($start) $query->where('date', '>=', Carbon::parse($start)->toDateString());
        if ($end) $query->where('date', '<=', Carbon::parse($end)->toDateString());

        $availabilities = $query->orderBy('date')->get()->keyBy(fn ($a) => $a->date->toDateString());

        // also collect appointment bookings in the range to compute per-slot bookings
        $appointmentsQuery = StudentAppointment::query()->where('status', '!=', 'cancelled');
        if ($start) $appointmentsQuery->where('scheduled_at', '>=', Carbon::parse($start)->startOfDay());
        if ($end) $appointmentsQuery->where('scheduled_at', '<=', Carbon::parse($end)->endOfDay());

        $appointments = $appointmentsQuery->get();

        $result = [];
        $slotKeys = ['09:00', '11:00', '13:00', '15:00'];

        // Build map of bookings per date and slot
        $bookings = [];
        foreach ($appointments as $appt) {
            $d = $appt->scheduled_at?->toDateString();
            $t = $appt->scheduled_at?->format('H:i');
            $bookings[$d][$t] = ($bookings[$d][$t] ?? 0) + 1;
        }

        $startDate = $start ? Carbon::parse($start)->startOfDay() : Carbon::today()->startOfDay();
        $endDate = $end ? Carbon::parse($end)->endOfDay() : (clone $startDate)->addDays(41)->endOfDay();

        for ($dt = $startDate->copy(); $dt->lte($endDate); $dt->addDay()) {
            $dateKey = $dt->toDateString();
            $availability = $availabilities->get($dateKey);

            $slots = [];
            foreach ($slotKeys as $slot) {
                $isOpen = false;
                if ($availability && is_array($availability->slots)) {
                    $isOpen = in_array($slot, array_keys($availability->slots ?? []));
                }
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

    public function destroyAvailability(Request $request, ClinicAvailability $clinicAvailability)
    {
        if (! Schema::hasTable('clinic_availabilities')) {
            return response()->json(['ok' => false, 'message' => 'Availability calendar table is not migrated yet.'], 503);
        }

        $clinicAvailability->delete();
        return response()->json(['ok' => true]);
    }
}

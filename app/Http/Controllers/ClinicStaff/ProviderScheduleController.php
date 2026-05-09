<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\StudentAppointment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProviderScheduleController extends Controller
{
    private const PHYSICIAN_TYPES = ['General'];
    private const DENTIST_TYPES   = ['Cleaning', 'Pasta'];

    public function index(Request $request, string $specialty)
    {
        $this->validateSpecialty($specialty);

        $today = Carbon::today();
        $types = $this->typesForSpecialty($specialty);

        $summary = [
            'thisMonth' => StudentAppointment::query()
                ->where('status', 'approved')
                ->whereIn('appointment_type', $types)
                ->whereMonth('scheduled_at', $today->month)
                ->whereYear('scheduled_at', $today->year)
                ->count(),
            'today' => StudentAppointment::query()
                ->where('status', 'approved')
                ->whereIn('appointment_type', $types)
                ->whereDate('scheduled_at', $today)
                ->count(),
            'pending' => StudentAppointment::query()
                ->where('status', 'pending')
                ->whereIn('appointment_type', $types)
                ->count(),
        ];

        return Inertia::render('ClinicStaff/ProviderSchedule', [
            'specialty' => $specialty,
            'summary'   => $summary,
        ]);
    }

    public function appointments(Request $request, string $specialty)
    {
        $this->validateSpecialty($specialty);

        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end'   => ['required', 'date', 'after_or_equal:start'],
        ]);

        $types = $this->typesForSpecialty($specialty);
        $start = Carbon::parse($validated['start'])->startOfDay();
        $end   = Carbon::parse($validated['end'])->endOfDay();

        $appointments = StudentAppointment::query()
            ->where('status', 'approved')
            ->whereIn('appointment_type', $types)
            ->whereBetween('scheduled_at', [$start, $end])
            ->orderBy('scheduled_at')
            ->get([
                'id',
                'full_name',
                'id_number',
                'student_number',
                'scheduled_at',
                'appointment_type',
                'clinic_branch',
                'reason',
                'status',
            ])
            ->map(fn (StudentAppointment $a) => [
                'id'               => $a->id,
                'full_name'        => $a->full_name,
                'id_number'        => $a->id_number,
                'student_number'   => $a->student_number,
                'scheduled_at'     => optional($a->scheduled_at)->toIso8601String(),
                'appointment_type' => $a->appointment_type,
                'clinic_branch'    => $a->clinic_branch,
                'reason'           => $a->reason,
                'status'           => $a->status,
            ]);

        return response()->json($appointments);
    }

    private function validateSpecialty(string $specialty): void
    {
        if (! in_array($specialty, ['physician', 'dentist'], true)) {
            abort(404);
        }
    }

    private function typesForSpecialty(string $specialty): array
    {
        return $specialty === 'physician' ? self::PHYSICIAN_TYPES : self::DENTIST_TYPES;
    }
}

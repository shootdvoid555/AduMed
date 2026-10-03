<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\DentalRecord;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OdontogramController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/Odontogram');
    }

    private function currentClinicBranch(): ?string
    {
        return auth()->user()?->clinicStaff?->clinic_branch;
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_number' => ['required', function ($attribute, $value, $fail) {
                if (!Student::where('student_number', $value)->exists() && !Employee::where('employee_number', $value)->exists()) {
                    $fail('The selected patient could not be found.');
                }
            }],
            'chart' => 'required|array',
            'appointment_id' => 'nullable|integer|exists:student_appointments,id',
        ]);

        $isEmployee = Employee::where('employee_number', $validated['student_number'])->exists();
        $branch = $this->currentClinicBranch();

        $record = DB::transaction(function () use ($validated, $isEmployee, $branch) {
            if (!empty($validated['appointment_id'])) {
                // Dental workflow is fulfilling an existing Approved appointment
                // (routed here from the Provider Schedule card) — mark it completed.
                $appointment = StudentAppointment::lockForCompletion(
                    (int) $validated['appointment_id'],
                    (string) $validated['student_number'],
                    $branch,
                    ['Cleaning', 'Pasta'],
                );

                if ($appointment->status !== 'completed') {
                    $appointment->update(['status' => 'completed']);
                }
            }

            // Every save is a new dated visit, so earlier Cleaning/Pasta charts stay in the patient's history.
            return DentalRecord::create([
                ...($isEmployee
                    ? ['employee_number' => $validated['student_number']]
                    : ['student_number' => $validated['student_number']]),
                'clinic_branch' => $branch,
                'chart' => $validated['chart'],
                'submitted_by' => auth()->user()?->name ?? 'Staff',
            ]);
        });

        return response()->json([
            'message' => 'Odontogram saved successfully.',
            'chart' => $record->chart,
            'submitted_by' => $record->submitted_by,
            'updated_at' => $record->updated_at?->toIso8601String(),
        ], 200);
    }
}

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

    public function show(string $studentNumber): JsonResponse
    {
        $student = Student::where('student_number', $studentNumber)->first();
        $employee = $student ? null : Employee::where('employee_number', $studentNumber)->first();

        if (!$student && !$employee) {
            return response()->json(['message' => 'Patient not found.'], 404);
        }

        $branch = $this->currentClinicBranch();

        // Branch-scoped staff only see their own branch's chart for this patient;
        // global-access staff (SuperAdmin, Director) fall through to the patient's
        // most recently updated chart across every branch — full history stays reachable.
        $record = DentalRecord::query()
            ->when(
                $employee,
                fn ($query) => $query->where('employee_number', $employee->employee_number),
                fn ($query) => $query->where('student_number', $student->student_number),
            )
            ->when($branch !== null, fn ($query) => $query->where('clinic_branch', $branch))
            ->latest('updated_at')
            ->first();

        return response()->json([
            'chart' => $record?->chart,
            'submitted_by' => $record?->submitted_by,
            'updated_at' => $record?->updated_at?->toIso8601String(),
        ]);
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

            // Keyed by branch too, so each branch keeps its own chart for a patient
            // rather than one branch's edits overwriting another's.
            return DentalRecord::updateOrCreate(
                [
                    ...($isEmployee
                        ? ['employee_number' => $validated['student_number']]
                        : ['student_number' => $validated['student_number']]),
                    'clinic_branch' => $branch,
                ],
                [
                    'chart' => $validated['chart'],
                    'submitted_by' => auth()->user()?->name ?? 'Staff',
                ],
            );
        });

        return response()->json([
            'message' => 'Odontogram saved successfully.',
            'chart' => $record->chart,
            'submitted_by' => $record->submitted_by,
            'updated_at' => $record->updated_at?->toIso8601String(),
        ], 200);
    }
}

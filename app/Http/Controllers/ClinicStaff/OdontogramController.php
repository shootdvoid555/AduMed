<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\DentalRecord;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OdontogramController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/Odontogram');
    }

    public function show(string $studentNumber): JsonResponse
    {
        $student = Student::where('student_number', $studentNumber)->first();
        $employee = $student ? null : Employee::where('employee_number', $studentNumber)->first();

        if (!$student && !$employee) {
            return response()->json(['message' => 'Patient not found.'], 404);
        }

        $record = $employee
            ? DentalRecord::where('employee_number', $employee->employee_number)->first()
            : DentalRecord::where('student_number', $student->student_number)->first();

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
        ]);

        $isEmployee = Employee::where('employee_number', $validated['student_number'])->exists();

        $record = DentalRecord::updateOrCreate(
            $isEmployee
                ? ['employee_number' => $validated['student_number']]
                : ['student_number' => $validated['student_number']],
            [
                'chart' => $validated['chart'],
                'submitted_by' => auth()->user()?->name ?? 'Staff',
            ],
        );

        return response()->json([
            'message' => 'Odontogram saved successfully.',
            'chart' => $record->chart,
            'submitted_by' => $record->submitted_by,
            'updated_at' => $record->updated_at?->toIso8601String(),
        ], 200);
    }
}

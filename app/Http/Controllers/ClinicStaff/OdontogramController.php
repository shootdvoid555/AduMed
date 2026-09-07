<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\DentalRecord;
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

        if (!$student) {
            return response()->json(['message' => 'Student not found.'], 404);
        }

        $record = DentalRecord::where('student_number', $student->student_number)->first();

        return response()->json([
            'chart' => $record?->chart,
            'submitted_by' => $record?->submitted_by,
            'updated_at' => $record?->updated_at?->toIso8601String(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_number' => 'required|exists:students,student_number',
            'chart' => 'required|array',
        ]);

        $record = DentalRecord::updateOrCreate(
            ['student_number' => $validated['student_number']],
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

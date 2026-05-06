<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\PatientMedicalInfo;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalTriageController extends Controller
{
    /**
     * Show the Clinical Triage page
     */
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/ClinicalTriage');
    }

    /**
     * Search for a patient by student number
     */
    public function searchPatient(Request $request): JsonResponse
    {
        // Accept either `patient_id` (preferred) or `id` (legacy param)
        $request->validate([
            'id' => 'nullable',
            'patient_id' => 'nullable',
        ]);

        try {
            $query = $request->input('patient_id') ?? $request->input('id');

            if (!$query) {
                return response()->json(['message' => 'No patient identifier provided.'], 422);
            }

            // Normalize search query to support both formats:
            // - 8-digit format: 20260001 -> 2026-0001
            // - Standard format: 2026-0001 (as-is)
            $normalizedStudentNumber = null;
            if (preg_match('/^\d{8}$/', $query)) {
                $normalizedStudentNumber = substr($query, 0, 4) . '-' . substr($query, 4);
            }

            // Search for patient by student_number in PatientMedicalInfo
            $medicalInfo = PatientMedicalInfo::where('student_number', $query)
                ->orWhere('student_number', $normalizedStudentNumber)
                ->first();

            if (!$medicalInfo) {
                return response()->json(['message' => 'Patient not found.'], 404);
            }

            $student = $medicalInfo->student;
            if (!$student) {
                return response()->json(['message' => 'Patient record not found.'], 404);
            }

            // Get related data
            $totalVisits = StudentAppointment::where('student_number', $student->student_number)->count();

            $patientData = [
                'id' => $student->student_number,
                'user' => [
                    'id' => $student->student_number,
                    'name' => $student->name,
                    'email' => null,
                    'avatar_url' => null,
                    'student_id' => $student->student_number,
                ],
                'program' => $student->department ?? 'General',
                'role' => 'Student',
                'year_level' => null,
                'college' => $student->college ?? null,
                'total_visits' => $totalVisits,
                'active_cases' => 0,
            ];

            return response()->json($patientData);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error searching patient: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get medical history for a patient
     */
    public function getMedicalHistory(string $patientId): JsonResponse
    {
        try {
            $student = Student::where('student_number', $patientId)->first();
            if (!$student) {
                return response()->json(['message' => 'Student not found.'], 404);
            }

            // Get past appointments with triage info
            $history = StudentAppointment::query()
                ->where('student_number', $student->student_number)
                ->orderBy('appointment_date', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($appointment) {
                    return [
                        'id' => $appointment->id,
                        'condition_name' => $appointment->chief_complaint ?? 'General Consultation',
                        'status' => $this->getAppointmentStatus($appointment),
                        'date' => $appointment->appointment_date,
                        'doctor_name' => 'Staff',
                        'notes' => $appointment->additional_notes ?? null,
                    ];
                })
                ->toArray();

            return response()->json($history);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error fetching medical history: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Submit a new consultation record
     */
    public function storeConsultation(Request $request): JsonResponse
    {
        $request->validate([
            'student_id' => 'required|exists:students,student_number',
            'vitals.blood_pressure' => 'nullable|string',
            'vitals.temperature' => 'nullable|numeric',
            'symptom_assessments' => 'required|array|min:1',
            'symptom_assessments.*.body_region' => 'required|string',
            'symptom_assessments.*.symptoms' => 'required|array|min:1',
            'nurse_remarks' => 'required|string',
            'follow_up_plan.requires_follow_up' => 'required|boolean',
            'follow_up_plan.preferred_date' => 'nullable|date_format:Y-m-d',
            'follow_up_plan.preferred_time' => 'nullable|string',
            'follow_up_plan.reason' => 'nullable|string',
        ]);

        try {
            $student = Student::where('student_number', $request->input('student_id'))->first();
            if (!$student) {
                return response()->json(['message' => 'Student record not found.'], 404);
            }

            // Create or update appointment with consultation data
            $appointment = StudentAppointment::create([
                'student_number' => $student->student_number,
                'appointment_date' => now(),
                'chief_complaint' => collect($request->input('symptom_assessments'))
                    ->pluck('body_region')
                    ->join(', '),
                'additional_notes' => $request->input('nurse_remarks'),
                'consultation_vitals' => json_encode([
                    'blood_pressure' => $request->input('vitals.blood_pressure'),
                    'temperature' => $request->input('vitals.temperature'),
                ]),
                'consultation_symptoms' => json_encode($request->input('symptom_assessments')),
                'follow_up_plan' => json_encode($request->input('follow_up_plan')),
                'status' => 'completed',
            ]);

            return response()->json([
                'message' => 'Consultation record submitted successfully.',
                'data' => $appointment,
            ], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error submitting consultation: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Helper method to determine appointment status
     */
    private function getAppointmentStatus($appointment): string
    {
        if ($appointment->status === 'completed') {
            return 'resolved';
        } elseif ($appointment->status === 'pending' || $appointment->status === 'approved') {
            return 'active';
        }
        return 'pending';
    }
}

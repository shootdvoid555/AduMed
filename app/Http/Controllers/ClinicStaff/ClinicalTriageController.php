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
     * Search for a patient by ID / Adamson ID
     */
    public function searchPatient(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|string',
        ]);

        try {
            $query = $request->input('id');

            // First try to find by student_id, then by user ID
            $user = User::query()
                ->where('id', $query)
                ->orWhere('email', $query)
                ->first();

            if (!$user) {
                $student = Student::query()
                    ->where('student_id', $query)
                    ->orWhere('id', $query)
                    ->first();

                if (!$student) {
                    return response()->json(['message' => 'Patient not found.'], 404);
                }

                $user = $student->user;
                if (!$user) {
                    return response()->json(['message' => 'User not found for this student.'], 404);
                }
            }

            // Get related data
            $student = $user->student;
            $totalVisits = StudentAppointment::where('student_id', $student?->id)->count();

            // Get basic info if available
            $medicalInfo = $student ? PatientMedicalInfo::where('student_id', $student->id)->first() : null;

            $patientData = [
                'id' => $user->id,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatar_url ?? null,
                    'student_id' => $student?->student_id ?? $user->id,
                ],
                'basic_info' => $medicalInfo ? [
                    'date_of_birth' => $medicalInfo->date_of_birth,
                    'blood_type' => $medicalInfo->blood_type,
                    'emergency_contact' => $medicalInfo->emergency_contact,
                ] : null,
                'program' => $student?->program ?? 'General',
                'role' => $user->roles->first()?->name ?? 'Student',
                'year_level' => $student?->year_level ?? null,
                'college' => $student?->college ?? null,
                'total_visits' => $totalVisits,
                'active_cases' => 0, // Can be calculated based on appointments/triage records
            ];

            return response()->json($patientData);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error searching patient: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get medical history for a patient
     */
    public function getMedicalHistory(int $patientId): JsonResponse
    {
        try {
            $user = User::find($patientId);
            if (!$user) {
                return response()->json(['message' => 'User not found.'], 404);
            }

            $student = $user->student;
            if (!$student) {
                return response()->json([]);
            }

            // Get past appointments with triage info
            $history = StudentAppointment::query()
                ->where('student_id', $student->id)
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
            'patient_id' => 'required|exists:users,id',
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
            $user = User::find($request->input('patient_id'));
            if (!$user) {
                return response()->json(['message' => 'User not found.'], 404);
            }

            $student = $user->student;
            if (!$student) {
                return response()->json(['message' => 'Student record not found.'], 404);
            }

            // Create or update appointment with consultation data
            $appointment = StudentAppointment::create([
                'student_id' => $student->id,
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

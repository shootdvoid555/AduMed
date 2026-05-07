<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\DispensingRecord;
use App\Models\InventoryItem;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\PatientMedicalInfo;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalTriageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ClinicStaff/ClinicalTriage');
    }

    public function searchPatient(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'nullable',
            'patient_id' => 'nullable',
        ]);

        try {
            $query = $request->input('patient_id') ?? $request->input('id');

            if (!$query) {
                return response()->json(['message' => 'No patient identifier provided.'], 422);
            }

            $normalizedStudentNumber = null;
            if (preg_match('/^\d{8}$/', $query)) {
                $normalizedStudentNumber = substr($query, 0, 4) . '-' . substr($query, 4);
            }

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

    public function getMedicalHistory(string $patientId): JsonResponse
    {
        try {
            $student = Student::where('student_number', $patientId)->first();
            if (!$student) {
                return response()->json(['message' => 'Student not found.'], 404);
            }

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

    public function searchInventory(Request $request): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:100']);

        $q = $request->input('q', '');

        $items = InventoryItem::query()
            ->when($q, fn($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'category', 'unit', 'quantity']);

        return response()->json($items);
    }

    public function dispense(Request $request): JsonResponse
    {
        $request->validate([
            'student_number' => 'required|exists:students,student_number',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:inventory_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $dispensedItems = [];

                foreach ($request->input('items') as $item) {
                    $inventoryItem = InventoryItem::lockForUpdate()->find($item['id']);

                    if (!$inventoryItem || $inventoryItem->quantity < $item['quantity']) {
                        $itemLabel = $inventoryItem ? $inventoryItem->name : 'item #' . $item['id'];
                        abort(422, "Insufficient stock for {$itemLabel}.");
                    }

                    $inventoryItem->decrement('quantity', $item['quantity']);

                    $dispensedItems[] = [
                        'id' => $inventoryItem->id,
                        'name' => $inventoryItem->name,
                        'quantity' => $item['quantity'],
                        'unit' => $inventoryItem->unit,
                    ];
                }

                $staffName = auth()->user() ? auth()->user()->name : 'Staff';

                DispensingRecord::create([
                    'student_number' => $request->input('student_number'),
                    'appointment_id' => null,
                    'dispensed_by' => $staffName,
                    'dispensed_items' => $dispensedItems,
                    'notes' => $request->input('notes'),
                ]);
            });

            return response()->json(['message' => 'Items dispensed successfully.'], 201);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error dispensing items: ' . $e->getMessage()], 500);
        }
    }

    public function storeConsultation(Request $request): JsonResponse
    {
        $request->validate([
            'student_id' => 'required|exists:students,student_number',
            'vitals.blood_pressure' => 'nullable|string',
            'vitals.temperature' => 'nullable|numeric',
            'symptom_assessments' => 'required|array|min:1',
            'symptom_assessments.*.body_region' => 'required|string',
            'symptom_assessments.*.symptoms' => 'required|array|min:1',
            'nurse_remarks' => 'nullable|string',
            'follow_up_plan.requires_follow_up' => 'required|boolean',
            'follow_up_plan.preferred_date' => 'nullable|date_format:Y-m-d',
            'follow_up_plan.preferred_time' => 'nullable|string',
            'follow_up_plan.reason' => 'nullable|string',
            'dispensed_items' => 'nullable|array',
            'dispensed_items.*.id' => 'required_with:dispensed_items|integer|exists:inventory_items,id',
            'dispensed_items.*.quantity' => 'required_with:dispensed_items|integer|min:1',
        ]);

        try {
            $student = Student::where('student_number', $request->input('student_id'))->first();
            if (!$student) {
                return response()->json(['message' => 'Student record not found.'], 404);
            }

            $appointment = DB::transaction(function () use ($request, $student) {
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

                $dispensedItemsInput = $request->input('dispensed_items', []);
                if (!empty($dispensedItemsInput)) {
                    $dispensedItems = [];

                    foreach ($dispensedItemsInput as $item) {
                        $inventoryItem = InventoryItem::lockForUpdate()->find($item['id']);

                        if (!$inventoryItem || $inventoryItem->quantity < $item['quantity']) {
                            $itemLabel = $inventoryItem ? $inventoryItem->name : 'item #' . $item['id'];
                            abort(422, "Insufficient stock for {$itemLabel}.");
                        }

                        $inventoryItem->decrement('quantity', $item['quantity']);

                        $dispensedItems[] = [
                            'id' => $inventoryItem->id,
                            'name' => $inventoryItem->name,
                            'quantity' => $item['quantity'],
                            'unit' => $inventoryItem->unit,
                        ];
                    }

                    $staffName = auth()->user() ? auth()->user()->name : 'Staff';

                    DispensingRecord::create([
                        'student_number' => $student->student_number,
                        'appointment_id' => $appointment->id,
                        'dispensed_by' => $staffName,
                        'dispensed_items' => $dispensedItems,
                        'notes' => null,
                    ]);
                }

                return $appointment;
            });

            return response()->json([
                'message' => 'Consultation record submitted successfully.',
                'data' => $appointment,
            ], 201);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error submitting consultation: ' . $e->getMessage()], 500);
        }
    }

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

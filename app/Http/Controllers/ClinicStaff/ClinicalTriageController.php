<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BodyRegion;
use App\Models\DentalRecord;
use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\PatientMedicalInfo;
use App\Models\Symptom;
use App\Services\Audit\Audit;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClinicalTriageController extends Controller
{
    public function __construct(private readonly InventoryStockService $stock)
    {
    }

    public function index(): Response
    {
        return Inertia::render('ClinicStaff/ClinicalTriage', [
            'bodyRegions' => BodyRegion::query()->orderBy('sort_order')->get(['id', 'key', 'name']),
        ]);
    }

    /**
     * The clinic branch of the currently logged-in staff member, to auto-tag records
     * created during this request. Null for global-access staff (SuperAdmin, Director).
     */
    private function currentClinicBranch(): ?string
    {
        return auth()->user()?->clinicStaff?->clinic_branch;
    }

    private function currentClinicId(): ?int
    {
        $staff = auth()->user()?->clinicStaff;

        if ($staff === null || $staff->clinic_branch === null) {
            return null;
        }

        return $staff->clinic_id ?? 0;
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

            // student_number/employee_number are bigint columns — Postgres throws
            // a type-cast error (surfacing as a 500) rather than just no match
            // when compared against a non-numeric value, so anything that isn't
            // a plain number can never be a valid id and is reported as not found.
            if (!ctype_digit((string) $query)) {
                return response()->json(['message' => 'Patient not found.'], 404);
            }

            $medicalInfo = PatientMedicalInfo::where('student_number', $query)
                ->orWhere('employee_number', $query)
                ->first();

            $patient = $medicalInfo
                ? ($medicalInfo->employee_number ? $medicalInfo->employee : $medicalInfo->student)
                : null;

            // A patient with no patient_medical_infos row is still a real patient —
            // fall back to the rosters so they are reachable from triage.
            if (!$patient) {
                $patient = Student::find($query) ?? Employee::find($query);
            }

            if (!$patient) {
                return response()->json(['message' => 'Patient not found.'], 404);
            }

            return response()->json($this->buildPatientPayload($patient));
        } catch (\Exception $e) {
            Log::error('Error searching patient.', ['exception' => $e]);

            return response()->json(['message' => 'Error searching patient.'], 500);
        }
    }

    /**
     * Build the triage patient payload shared by the medical-info and roster lookup paths.
     */
    private function buildPatientPayload(Student|Employee $patient): array
    {
        $isEmployee = $patient instanceof Employee;
        $numberColumn = $isEmployee ? 'employee_number' : 'student_number';

        $totalVisits = StudentAppointment::where($numberColumn, $patient->getKey())->count();

        return [
            'id' => $patient->getKey(),
            'user' => [
                'id' => $patient->getKey(),
                'name' => $patient->name,
                'email' => null,
                'avatar_url' => null,
                'student_id' => $patient->getKey(),
            ],
            // A student's course of study; an employee has none.
            'program' => ($isEmployee ? null : $patient->program) ?? 'General',
            'department' => $isEmployee ? $patient->department?->name : $patient->department,
            'role' => $isEmployee ? 'Employee' : 'Student',
            'year_level' => null,
            'college' => $isEmployee ? null : $patient->college?->name,
            'age' => $patient->age,
            'total_visits' => $totalVisits,
            'active_cases' => 0,
        ];
    }

    /**
     * Typeahead suggestions for the triage search bar. Matches on the student /
     * employee number as text, or on either name column.
     */
    public function suggestPatients(Request $request): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:100']);

        $q = trim((string) $request->input('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = '%' . strtolower($q) . '%';

        // MySQL spells the unbounded text cast CHAR; Postgres reads bare CHAR as
        // char(1) and would silently truncate the number to its first digit.
        $textType = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';

        $match = fn ($query, string $keyColumn) => $query
            ->whereRaw('CAST(' . $keyColumn . ' AS ' . $textType . ') LIKE ?', [$like])
            ->orWhereRaw('LOWER(first_name) LIKE ?', [$like])
            ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);

        $students = Student::query()
            ->with('college')
            ->where(fn ($query) => $match($query, 'student_number'))
            ->orderBy('last_name')
            ->limit(10)
            ->get();

        $employees = Employee::query()
            ->with('department')
            ->where(fn ($query) => $match($query, 'employee_number'))
            ->orderBy('last_name')
            ->limit(10)
            ->get();

        $suggestions = $students
            ->map(fn (Student $student) => [
                'id' => $student->getKey(),
                'name' => $student->name,
                'role' => 'Student',
                'department' => $student->department,
                'program' => $student->program,
                'college' => $student->college?->name,
            ])
            ->concat($employees->map(fn (Employee $employee) => [
                'id' => $employee->getKey(),
                'name' => $employee->name,
                'role' => 'Employee',
                'department' => $employee->department?->name,
                'program' => null,
                'college' => null,
            ]))
            ->take(10)
            ->values();

        return response()->json($suggestions);
    }

    /**
     * Deliberately not scoped by clinic_branch: staff need full patient history
     * regardless of which branch a past visit was recorded under.
     */
    public function getMedicalHistory(string $patientId): JsonResponse
    {
        try {
            $student = Student::where('student_number', $patientId)->first();
            $employee = $student ? null : Employee::where('employee_number', $patientId)->first();

            if (!$student && !$employee) {
                return response()->json(['message' => 'Patient not found.'], 404);
            }

            $numberColumn = $employee ? 'employee_number' : 'student_number';
            $numberValue = $employee ? $employee->employee_number : $student->student_number;

            $staffName = auth()->user()?->name ?? 'Staff';

            $appointments = StudentAppointment::query()
                ->where($numberColumn, $numberValue)
                ->whereNull('parent_appointment_id')
                ->with(['dispensingRecord', 'followUpVisits.dispensingRecord'])
                ->orderByRaw('COALESCE(appointment_date, scheduled_at, created_at) DESC')
                ->limit(10)
                ->get()
                ->map(function ($appointment) use ($staffName) {
                    $mapped = $this->mapAppointment($appointment, $staffName);
                    $mapped['children'] = $appointment->followUpVisits
                        ->sortBy(fn($a) => $a->appointment_date ?? $a->created_at)
                        ->map(fn($child) => $this->mapAppointment($child, $staffName))
                        ->values()
                        ->toArray();
                    return $mapped;
                });

            $dentalCharts = DentalRecord::query()
                ->where($numberColumn, $numberValue)
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(fn (DentalRecord $record) => [
                    // Negative so a chart id never collides with an appointment id in the same list.
                    'id' => -$record->id,
                    'parent_id' => null,
                    'condition_name' => 'Dental chart',
                    'consultation_type' => 'dental',
                    'source' => null,
                    'status' => 'completed',
                    'category' => 'dental',
                    'date' => $record->created_at?->toIso8601String(),
                    'doctor_name' => $record->submitted_by ?? 'Staff',
                    'clinic_branch' => $record->clinic_branch,
                    'notes' => null,
                    'additional_notes' => null,
                    'vitals' => null,
                    'symptoms' => null,
                    'dispensed_medicines' => [],
                    'dental_chart' => $record->chart,
                    'dental_remarks' => $record->remarks,
                    'children' => [],
                ]);

            $history = $appointments
                ->concat($dentalCharts)
                ->sortByDesc('date')
                ->take(10)
                ->values()
                ->all();

            return response()->json($history);
        } catch (\Exception $e) {
            Log::error('Error fetching medical history.', ['exception' => $e]);

            return response()->json(['message' => 'Error fetching medical history.'], 500);
        }
    }

    private function mapAppointment($appointment, string $staffName): array
    {
        $dispensedItems = $appointment->dispensingRecord?->dispensed_items ?? [];
        return [
            'id' => $appointment->id,
            'parent_id' => $appointment->parent_appointment_id,
            'condition_name' => $appointment->chief_complaint ?? 'General Consultation',
            'consultation_type' => $appointment->consultation_type,
            'source' => $appointment->source,
            'category' => in_array($appointment->appointment_type, StudentAppointment::DENTAL_SERVICE_TYPES, true) ? 'dental' : 'general',
            'status' => 'resolved',
            'date' => ($appointment->appointment_date ?? $appointment->scheduled_at ?? $appointment->created_at)?->toIso8601String(),
            'doctor_name' => $staffName,
            'notes' => $appointment->additional_notes ?? null,
            'additional_notes' => $appointment->additional_notes ?? null,
            'vitals' => $this->decodeJsonField($appointment->consultation_vitals),
            'symptoms' => $this->decodeJsonField($appointment->consultation_symptoms),
            'dispensed_medicines' => array_map(fn($item) => [
                'name' => $item['name'] ?? '',
                'quantity' => $item['quantity'] ?? 0,
                'unit' => $item['unit'] ?? '',
            ], is_array($dispensedItems) ? $dispensedItems : []),
        ];
    }

    public function searchInventory(Request $request): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:100']);

        $q = $request->input('q', '');

        $items = InventoryItem::query()
            ->forBranch($this->currentClinicId())
            ->when($q, fn($query) => $query->whereRaw('LOWER(name) LIKE ?', ['%' . strtolower($q) . '%']))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'category', 'unit', 'quantity', 'clinic_branch']);

        return response()->json($items);
    }

    public function dispense(Request $request): JsonResponse
    {
        $request->validate([
            'student_number' => ['required', function ($attribute, $value, $fail) {
                if (!Student::where('student_number', $value)->exists() && !Employee::where('employee_number', $value)->exists()) {
                    $fail('The selected patient could not be found.');
                }
            }],
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:inventory_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $patientNumber = $request->input('student_number');
                $isEmployee = Employee::where('employee_number', $patientNumber)->exists();

                $dispensedItems = [];
                $dispenseAudit = [];

                foreach ($request->input('items') as $item) {
                    $inventoryItem = InventoryItem::find($item['id']);

                    if (!$inventoryItem) {
                        abort(422, 'Insufficient stock for item #' . $item['id'] . '.');
                    }

                    $staffBranch = $this->currentClinicBranch();

                    if ($staffBranch !== null && $inventoryItem->clinic_branch !== null && $inventoryItem->clinic_branch !== $staffBranch) {
                        abort(422, 'This item belongs to a different clinic branch. Please search again.');
                    }

                    $before = $inventoryItem->quantity;
                    $breakdown = $this->stock->distribute($inventoryItem, $item['quantity']);
                    $after = $inventoryItem->refresh()->quantity;

                    $dispensedItems[] = [
                        'id' => $inventoryItem->id,
                        'name' => $inventoryItem->name,
                        'quantity' => $item['quantity'],
                        'unit' => $inventoryItem->unit,
                    ];

                    $dispenseAudit[] = [
                        'item' => $inventoryItem,
                        'quantity' => $item['quantity'],
                        'batches' => $breakdown,
                        'balance' => [$before, $after],
                    ];
                }

                $staffName = auth()->user() ? auth()->user()->name : 'Staff';

                $dispensingRecord = DispensingRecord::create([
                    'student_number' => $isEmployee ? null : $patientNumber,
                    'employee_number' => $isEmployee ? $patientNumber : null,
                    'appointment_id' => null,
                    'clinic_branch' => $this->currentClinicBranch(),
                    'dispensed_by' => $staffName,
                    'dispensed_items' => $dispensedItems,
                    'notes' => $request->input('notes'),
                ]);

                $patientType = $isEmployee ? 'employee' : 'student';

                foreach ($dispenseAudit as $entry) {
                    Audit::record(AuditLog::INVENTORY_DISPENSED, $entry['item'], [
                        'dispensing_record_id' => $dispensingRecord->id,
                        'appointment_id' => null,
                        'quantity' => $entry['quantity'],
                        'batches' => $entry['batches'],
                        'patient_type' => $patientType,
                        'balance' => $entry['balance'],
                    ]);
                }

                Audit::record(AuditLog::DISPENSED, $dispensingRecord, ['item_count' => count($dispensedItems)]);
            });

            return response()->json(['message' => 'Items dispensed successfully.'], 201);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error dispensing items.', ['exception' => $e]);

            return response()->json(['message' => 'Error dispensing items.'], 500);
        }
    }

    public function storeConsultation(Request $request): JsonResponse
    {
        $request->validate([
            'student_id' => ['required', function ($attribute, $value, $fail) {
                if (!Student::where('student_number', $value)->exists() && !Employee::where('employee_number', $value)->exists()) {
                    $fail('The selected patient could not be found.');
                }
            }],
            'parent_appointment_id' => 'nullable|integer|exists:student_appointments,id',
            'appointment_id' => 'nullable|integer|exists:student_appointments,id',
            'vitals.blood_pressure' => 'nullable|string',
            'vitals.temperature' => 'nullable|numeric',
            'symptom_assessments' => 'nullable|array',
            'symptom_assessments.*.body_region' => 'required_with:symptom_assessments|string',
            'symptom_assessments.*.symptoms' => 'required_with:symptom_assessments|array|min:1',
            'symptom_assessments.*.symptoms.*' => 'integer|exists:symptoms,id',
            'nurse_remarks' => 'nullable|string',
            'dispensed_items' => 'nullable|array',
            'dispensed_items.*.id' => 'required_with:dispensed_items|integer|exists:inventory_items,id',
            'dispensed_items.*.quantity' => 'required_with:dispensed_items|integer|min:1',
            'dispensed_notes' => 'nullable|string|max:500',
        ]);

        try {
            $student = Student::where('student_number', $request->input('student_id'))->first();
            $employee = $student ? null : Employee::where('employee_number', $request->input('student_id'))->first();

            if (!$student && !$employee) {
                return response()->json(['message' => 'Patient record not found.'], 404);
            }

            $clinicBranch = $this->currentClinicBranch();

            $symptoms = $this->resolveSymptomAssessments($request->input('symptom_assessments', []));

            $alreadyCompleted = false;

            $appointment = DB::transaction(function () use ($request, $student, $employee, $clinicBranch, $symptoms, &$alreadyCompleted) {
                $consultationData = [
                    'chief_complaint' => collect($symptoms)->pluck('body_region')->filter()->join(', ') ?: 'Follow-up Visit',
                    'additional_notes' => $request->input('nurse_remarks'),
                    'consultation_vitals' => [
                        'blood_pressure' => $request->input('vitals.blood_pressure'),
                        'temperature' => $request->input('vitals.temperature'),
                    ],
                    'consultation_symptoms' => $symptoms ?: null,
                    'consultation_type' => 'General Consultation',
                ];

                $appointmentId = $request->input('appointment_id');

                if ($appointmentId) {
                    // The consultation is fulfilling an existing Approved appointment
                    // (routed here from the Provider Schedule card) — update it in place
                    // rather than creating a duplicate record.
                    $appointment = StudentAppointment::lockForCompletion(
                        (int) $appointmentId,
                        (string) $request->input('student_id'),
                        $clinicBranch,
                        ['General'],
                    );

                    // Retry / refresh of an already-completed consultation: return it untouched.
                    if ($appointment->status === 'completed') {
                        $alreadyCompleted = true;

                        return $appointment;
                    }

                    $appointment->fill($consultationData);
                    $appointment->save();
                    $appointment->markCompleted($request->user()?->clinicStaff);
                    Audit::record(AuditLog::CONSULTATION_RECORDED, $appointment, ['consultation_type' => $consultationData['consultation_type']]);
                } else {
                    $appointment = StudentAppointment::create([
                        ...$consultationData,
                        'student_number' => $student?->student_number,
                        'employee_number' => $employee?->employee_number,
                        'parent_appointment_id' => $request->input('parent_appointment_id'),
                        'appointment_date' => now(),
                        'source' => StudentAppointment::SOURCE_WALK_IN,
                        'clinic_branch' => $clinicBranch,
                    ]);
                    $appointment->markCompleted($request->user()?->clinicStaff);
                    Audit::record(AuditLog::CONSULTATION_RECORDED, $appointment, ['consultation_type' => $consultationData['consultation_type']]);
                }

                $dispensedItemsInput = $request->input('dispensed_items', []);
                if (!empty($dispensedItemsInput)) {
                    $dispensedItems = [];
                    $dispenseAudit = [];

                    foreach ($dispensedItemsInput as $item) {
                        $inventoryItem = InventoryItem::find($item['id']);

                        if (!$inventoryItem) {
                            abort(422, 'Insufficient stock for item #' . $item['id'] . '.');
                        }

                        $before = $inventoryItem->quantity;
                        $breakdown = $this->stock->distribute($inventoryItem, $item['quantity']);
                        $after = $inventoryItem->refresh()->quantity;

                        $dispensedItems[] = [
                            'id' => $inventoryItem->id,
                            'name' => $inventoryItem->name,
                            'quantity' => $item['quantity'],
                            'unit' => $inventoryItem->unit,
                        ];

                        $dispenseAudit[] = [
                            'item' => $inventoryItem,
                            'quantity' => $item['quantity'],
                            'batches' => $breakdown,
                            'balance' => [$before, $after],
                        ];
                    }

                    $staffName = auth()->user() ? auth()->user()->name : 'Staff';

                    $dispensingRecord = DispensingRecord::create([
                        'student_number' => $student?->student_number,
                        'employee_number' => $employee?->employee_number,
                        'appointment_id' => $appointment->id,
                        'clinic_branch' => $clinicBranch,
                        'dispensed_by' => $staffName,
                        'dispensed_items' => $dispensedItems,
                        'notes' => $request->input('dispensed_notes'),
                    ]);

                    $patientType = $employee ? 'employee' : 'student';

                    foreach ($dispenseAudit as $entry) {
                        Audit::record(AuditLog::INVENTORY_DISPENSED, $entry['item'], [
                            'dispensing_record_id' => $dispensingRecord->id,
                            'appointment_id' => $appointment->id,
                            'quantity' => $entry['quantity'],
                            'batches' => $entry['batches'],
                            'patient_type' => $patientType,
                            'balance' => $entry['balance'],
                        ]);
                    }

                    Audit::record(AuditLog::DISPENSED, $dispensingRecord, ['item_count' => count($dispensedItems)]);
                }

                return $appointment;
            });

            if ($alreadyCompleted) {
                return response()->json([
                    'message' => 'This consultation was already completed.',
                    'data' => $appointment,
                ], 200);
            }

            return response()->json([
                'message' => 'Consultation record submitted successfully.',
                'data' => $appointment,
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Illuminate\Http\Exceptions\HttpResponseException | \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error submitting consultation.', ['exception' => $e]);

            return response()->json(['message' => 'Error submitting consultation.'], 500);
        }
    }

    /**
     * Resolves each submitted symptom id against the catalog and rejects
     * inactive symptoms or ones not applicable to the submitted body region
     * (region match or systemic) — the UI prevents this combination, but the
     * server is the source of truth. Returns the same
     * [{body_region, symptoms: string[]}] shape storeConsultation has always
     * persisted, now backed by catalog names instead of free text.
     *
     * @param array<int, array{body_region: string, symptoms: array<int, int>}> $assessments
     * @return array<int, array{body_region: string, symptoms: array<int, string>}>
     */
    private function resolveSymptomAssessments(array $assessments): array
    {
        $resolved = [];

        foreach ($assessments as $assessment) {
            $bodyRegionName = $assessment['body_region'] ?? null;
            $symptomIds = $assessment['symptoms'] ?? [];

            if (!$bodyRegionName || empty($symptomIds)) {
                continue;
            }

            $bodyRegion = BodyRegion::where('name', $bodyRegionName)->first();

            $symptoms = Symptom::with('bodyRegions')->whereIn('id', $symptomIds)->get();

            $names = [];

            foreach ($symptoms as $symptom) {
                if (!$symptom->is_active) {
                    throw ValidationException::withMessages([
                        'symptom_assessments' => "The symptom \"{$symptom->name}\" is no longer active.",
                    ]);
                }

                if (!$symptom->isApplicableToBodyRegion($bodyRegion)) {
                    throw ValidationException::withMessages([
                        'symptom_assessments' => "The symptom \"{$symptom->name}\" is not applicable to the region \"{$bodyRegionName}\".",
                    ]);
                }

                $names[] = $symptom->name;
            }

            $resolved[] = [
                'body_region' => $bodyRegionName,
                'symptoms' => $names,
            ];
        }

        return $resolved;
    }

    private function decodeJsonField(mixed $value): mixed
    {
        if (is_string($value)) {
            return json_decode($value, true);
        }
        return $value;
    }
}

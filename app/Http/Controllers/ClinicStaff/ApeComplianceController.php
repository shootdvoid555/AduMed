<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Ape\ApeDocumentUploader;
use App\Services\Ape\ApeRecordProvisioner;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clinic-staff side of Annual Physical Exam tracking. The list is built
 * straight from Employee/Student rather than ape_records, so every eligible
 * employee and student assistant shows up whether or not they have ever
 * logged in — records themselves are only created lazily, the first time
 * someone opens a detail view.
 */
class ApeComplianceController extends Controller
{
    public function __construct(
        private readonly ApeRecordProvisioner $provisioner,
        private readonly ApeDocumentUploader $uploader,
    ) {}

    public function index(Request $request): Response
    {
        $academicYear = $request->string('academic_year')->toString() ?: AcademicYear::current();

        $records = ApeRecord::query()
            ->forAcademicYear($academicYear)
            ->with('requiredTests.document')
            ->get()
            ->keyBy(fn (ApeRecord $record) => $record->employee_number ? "employee-{$record->employee_number}" : "student-{$record->student_number}");

        $employees = Employee::query()
            ->orderBy('last_name')
            ->get()
            ->map(fn (Employee $employee) => $this->rowFor('employee', $employee->employee_number, $employee->name, $employee->department, $records));

        $studentAssistants = Student::query()
            ->where('is_student_assistant', true)
            ->orderBy('last_name')
            ->get()
            ->map(fn (Student $student) => $this->rowFor('student', $student->student_number, $student->name, $student->student_assistant_department, $records));

        $all = $employees->concat($studentAssistants)->values();

        return Inertia::render('ClinicStaff/ApeCompliance/Index', [
            'academicYear' => $academicYear,
            'employeeRecords' => $employees->values(),
            'studentAssistantRecords' => $studentAssistants->values(),
            'stats' => [
                'total' => $all->count(),
                'cleared' => $all->where('status', ApeRecord::STATUS_CLEARED)->count(),
                'pending' => $all->where('status', '!=', ApeRecord::STATUS_CLEARED)->count(),
            ],
            'testLabels' => ApeRequiredTest::TEST_LABELS,
        ]);
    }

    private function rowFor(string $type, int $number, string $name, ?string $department, $records): array
    {
        $record = $records->get("{$type}-{$number}");
        $requiredCount = $record ? $record->requiredTests->count() : 0;
        $uploadedCount = $record ? $record->requiredTests->filter(fn (ApeRequiredTest $t) => $t->document !== null)->count() : 0;

        return [
            'type' => $type,
            'id' => $number,
            'name' => $name,
            'department' => $department,
            'status' => $record?->status ?? 'not_started',
            'documents_uploaded' => $uploadedCount,
            'documents_required' => $requiredCount,
        ];
    }

    public function show(Request $request, string $patientType, string $patientNumber): JsonResponse
    {
        $academicYear = $request->string('academic_year')->toString() ?: AcademicYear::current();

        [$record, $patient] = $this->resolveOrProvision($patientType, $patientNumber, $academicYear);

        if (! $record) {
            return response()->json(['message' => 'Patient not found or not eligible for APE tracking.'], 404);
        }

        $record->load('requiredTests.document.reviewedBy', 'requiredTests.addedBy');

        $pastRecords = ApeRecord::query()
            ->when($patientType === 'employee', fn ($q) => $q->where('employee_number', $patientNumber), fn ($q) => $q->where('student_number', $patientNumber))
            ->where('academic_year', '!=', $academicYear)
            ->orderByDesc('academic_year')
            ->withCount('requiredTests')
            ->get(['id', 'academic_year', 'status', 'cleared_at', 'remarks']);

        return response()->json([
            'record' => [
                'id' => $record->id,
                'academic_year' => $record->academic_year,
                'status' => $record->status,
                'remarks' => $record->remarks,
                'cleared_at' => $record->cleared_at?->toIso8601String(),
                'can_be_cleared' => $record->canBeCleared(),
            ],
            'patient' => [
                'type' => $patientType,
                'id' => $patientNumber,
                'name' => $patient->name,
                'department' => $patientType === 'employee' ? $patient->department : $patient->student_assistant_department,
            ],
            'requiredTests' => $record->requiredTests->map(fn (ApeRequiredTest $test) => [
                'id' => $test->id,
                'test_type' => $test->test_type,
                'label' => $test->label(),
                'is_default' => $test->is_default,
                'document' => $test->document ? [
                    'id' => $test->document->id,
                    'original_filename' => $test->document->original_filename,
                    'mime_type' => $test->document->mime_type,
                    'file_size' => $test->document->file_size,
                    'uploaded_at' => $test->document->uploaded_at?->toIso8601String(),
                    'reviewed_at' => $test->document->reviewed_at?->toIso8601String(),
                    'reviewed_by' => Role::LABELS[$test->document->reviewedBy?->role] ?? null,
                ] : null,
            ]),
            'availableTestTypes' => collect(ApeRequiredTest::TEST_TYPES)
                ->diff($record->requiredTests->pluck('test_type'))
                ->map(fn ($type) => ['value' => $type, 'label' => ApeRequiredTest::TEST_LABELS[$type]])
                ->values(),
            'pastRecords' => $pastRecords,
        ]);
    }

    /**
     * @return array{0: ?ApeRecord, 1: Student|Employee|null}
     */
    private function resolveOrProvision(string $patientType, string $patientNumber, string $academicYear): array
    {
        if ($patientType === 'employee') {
            $employee = Employee::where('employee_number', $patientNumber)->first();
            if (! $employee) {
                return [null, null];
            }

            $record = $academicYear === AcademicYear::current()
                ? $this->provisioner->forEmployee($employee)
                : ApeRecord::where('employee_number', $patientNumber)->where('academic_year', $academicYear)->first();

            return [$record, $employee];
        }

        $student = Student::where('student_number', $patientNumber)->where('is_student_assistant', true)->first();
        if (! $student) {
            return [null, null];
        }

        $record = $academicYear === AcademicYear::current()
            ? $this->provisioner->forStudent($student)
            : ApeRecord::where('student_number', $patientNumber)->where('academic_year', $academicYear)->first();

        return [$record, $student];
    }

    public function storeRequiredTest(Request $request, ApeRecord $apeRecord): JsonResponse
    {
        $this->authorizeTestManagement();

        $validated = $request->validate([
            'test_type' => ['required', 'string', 'in:'.implode(',', ApeRequiredTest::TEST_TYPES)],
        ]);

        if ($apeRecord->requiredTests()->where('test_type', $validated['test_type'])->exists()) {
            throw ValidationException::withMessages(['test_type' => 'That test is already required for this record.']);
        }

        $test = $apeRecord->requiredTests()->create([
            'test_type' => $validated['test_type'],
            'is_default' => false,
            'added_by' => auth()->user()?->clinicStaff?->id,
        ]);

        return response()->json(['id' => $test->id, 'test_type' => $test->test_type, 'label' => $test->label()], 201);
    }

    public function uploadDocument(Request $request, ApeRequiredTest $apeRequiredTest): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $staff = auth()->user()?->clinicStaff;

        $document = $this->uploader->upload($apeRequiredTest, $request->file('file'), 'clinic_staff', $staff?->id ?? 0);

        return response()->json([
            'id' => $document->id,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'uploaded_at' => $document->uploaded_at?->toIso8601String(),
        ], 201);
    }

    public function setReviewed(Request $request, ApeRequiredTest $apeRequiredTest): JsonResponse
    {
        $document = $apeRequiredTest->document;

        if (! $document) {
            return response()->json(['message' => 'No document has been uploaded for this test yet.'], 422);
        }

        $validated = $request->validate([
            'reviewed' => ['required', 'boolean'],
        ]);

        $document->update($validated['reviewed']
            ? ['reviewed_at' => now(), 'reviewed_by' => auth()->user()?->clinicStaff?->id]
            : ['reviewed_at' => null, 'reviewed_by' => null]);

        return response()->json(['reviewed_at' => $document->reviewed_at?->toIso8601String()]);
    }

    public function updateRemarks(Request $request, ApeRecord $apeRecord): JsonResponse
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string'],
        ]);

        $apeRecord->update(['remarks' => $validated['remarks']]);

        return response()->json(['remarks' => $apeRecord->remarks]);
    }

    public function clear(ApeRecord $apeRecord): JsonResponse
    {
        $apeRecord->load('requiredTests.document');

        if (! $apeRecord->canBeCleared()) {
            return response()->json(['message' => 'Every required test must be uploaded and reviewed before clearance.'], 422);
        }

        $apeRecord->update([
            'status' => ApeRecord::STATUS_CLEARED,
            'cleared_at' => now(),
            'cleared_by' => auth()->user()?->clinicStaff?->id,
        ]);

        return response()->json(['status' => $apeRecord->status, 'cleared_at' => $apeRecord->cleared_at->toIso8601String()]);
    }

    public function downloadDocument(ApeDocument $apeDocument)
    {
        return Storage::disk(config('ape.documents_disk'))->response($apeDocument->file_path, $apeDocument->original_filename);
    }

    public function deleteDocument(ApeDocument $apeDocument): JsonResponse
    {
        Storage::disk(config('ape.documents_disk'))->delete($apeDocument->file_path);
        $apeDocument->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    /**
     * The base "ape_compliance" permission lets Physician, Director and
     * Super Admin all view and review the page, but assigning extra required
     * tests is reserved for whoever can actually order the extra labs.
     */
    private function authorizeTestManagement(): void
    {
        $role = auth()->user()?->clinicStaff?->role;

        abort_unless(in_array($role, [Role::PHYSICIAN, Role::DIRECTOR, Role::SUPER_ADMIN], true), 403);
    }
}

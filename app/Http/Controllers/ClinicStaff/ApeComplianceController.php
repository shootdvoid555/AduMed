<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\ApeDocument;
use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Ape\ApeDocumentStorage;
use App\Services\Ape\ApeDocumentUploader;
use App\Services\Ape\ApeRecordProvisioner;
use App\Services\Audit\Audit;
use App\Support\AcademicYear;
use App\Support\Rbac\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
    public const PER_PAGE = 15;

    public function __construct(
        private readonly ApeRecordProvisioner $provisioner,
        private readonly ApeDocumentUploader $uploader,
        private readonly ApeDocumentStorage $documentStorage,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['employee', 'student'])],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['all', 'not_started', 'pending', 'cleared'])],
        ]);
        $filters['tab'] ??= 'employee';
        $filters['status'] ??= 'all';

        $academicYear = $request->string('academic_year')->toString() ?: AcademicYear::current();

        $isEmployeeTab = $filters['tab'] === 'employee';
        $numberColumn = $isEmployeeTab ? 'employee_number' : 'student_number';
        $query = $isEmployeeTab ? $this->employeePopulation() : $this->studentAssistantPopulation();

        if ($filters['status'] !== 'all') {
            match ($filters['status']) {
                'cleared' => $this->whereRecordStatus($query, $numberColumn, $academicYear, [ApeRecord::STATUS_CLEARED]),
                'pending' => $this->whereRecordStatus($query, $numberColumn, $academicYear, [ApeRecord::STATUS_PENDING, ApeRecord::STATUS_INCOMPLETE]),
                'not_started' => $this->whereRecordStatus($query, $numberColumn, $academicYear, null, none: true),
            };
        }

        if (filled($filters['search'] ?? null)) {
            $like = '%'.addcslashes(Str::lower(trim($filters['search'])), '%_\\').'%';
            $query->where(function (Builder $q) use ($like, $isEmployeeTab, $numberColumn) {
                $q->whereRaw("LOWER(COALESCE(first_name || ' ' || COALESCE(middle_initial || '. ', '') || last_name || COALESCE(' ' || suffix, ''), '')) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("CAST($numberColumn AS VARCHAR(20)) LIKE ? ESCAPE '\\'", [$like]);

                if ($isEmployeeTab) {
                    $q->orWhereHas('department', fn (Builder $d) => $d->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like]));
                } else {
                    $q->orWhereRaw("LOWER(COALESCE(student_assistant_department, '')) LIKE ? ESCAPE '\\'", [$like]);
                }
            });
        }

        $page = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy($numberColumn)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Only this page's records are loaded, not the whole academic year.
        $type = $isEmployeeTab ? 'employee' : 'student';
        $records = ApeRecord::query()
            ->forAcademicYear($academicYear)
            ->whereIn($numberColumn, $page->getCollection()->pluck($numberColumn))
            ->with('requiredTests.document')
            ->get()
            ->keyBy(fn (ApeRecord $record) => "{$type}-{$record->{$numberColumn}}");

        $page->through(fn (Employee|Student $patient) => $this->rowFor(
            $type,
            $patient->{$numberColumn},
            $patient->name,
            $isEmployeeTab ? $patient->department?->name : $patient->student_assistant_department,
            $records,
        ));

        // Stats cover the whole population, independent of tab, filters and page.
        $total = $this->employeePopulation()->count() + $this->studentAssistantPopulation()->count();
        $cleared = $this->whereRecordStatus($this->employeePopulation(), 'employee_number', $academicYear, [ApeRecord::STATUS_CLEARED])->count()
            + $this->whereRecordStatus($this->studentAssistantPopulation(), 'student_number', $academicYear, [ApeRecord::STATUS_CLEARED])->count();

        return Inertia::render('ClinicStaff/ApeCompliance/Index', [
            'academicYear' => $academicYear,
            'records' => $page,
            'filters' => [
                'tab' => $filters['tab'],
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'],
            ],
            'stats' => [
                'total' => $total,
                'cleared' => $cleared,
                'pending' => $total - $cleared,
            ],
            'testLabels' => ApeRequiredTest::TEST_LABELS,
        ]);
    }

    private function employeePopulation(): Builder
    {
        return Employee::query()->with('department');
    }

    private function studentAssistantPopulation(): Builder
    {
        return Student::query()->where('is_student_assistant', true);
    }

    /**
     * Restrict to people whose APE record for the year has one of $statuses
     * (any record when null). With $none, invert it: people with no such
     * record. "Not started" is the absence of any record, since records are
     * only created the first time someone opens a detail view.
     *
     * @param  list<string>|null  $statuses
     */
    private function whereRecordStatus(Builder $query, string $numberColumn, string $academicYear, ?array $statuses, bool $none = false): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->whereExists(
            function ($sub) use ($numberColumn, $table, $academicYear, $statuses) {
                $sub->selectRaw('1')
                    ->from('ape_records')
                    ->whereColumn("ape_records.$numberColumn", "$table.$numberColumn")
                    ->where('ape_records.academic_year', $academicYear);

                if ($statuses !== null) {
                    $sub->whereIn('ape_records.status', $statuses);
                }
            },
            not: $none,
        );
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
            'department' => $department ?? 'Unassigned',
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
                'department' => $patientType === 'employee' ? $patient->department?->name : $patient->student_assistant_department,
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
        // Same lock order as patient replacement and deletion and staff
        // clearance: parent record, then document, both re-read inside one
        // transaction. A replacement or deletion in flight either commits
        // first (and is seen here: the reset review, or no document) or waits
        // until this review commits.
        $document = DB::transaction(function () use ($request, $apeRequiredTest): ?ApeDocument {
            ApeRecord::query()->lockForUpdate()->findOrFail($apeRequiredTest->ape_record_id);

            // Looked up by this required test, so it can only be the document
            // that currently belongs to this test (and so to that record).
            $document = ApeDocument::query()
                ->where('ape_required_test_id', $apeRequiredTest->id)
                ->lockForUpdate()
                ->first();

            if (! $document) {
                return null;
            }

            $validated = $request->validate([
                'reviewed' => ['required', 'boolean'],
            ]);

            $document->update($validated['reviewed']
                ? ['reviewed_at' => now(), 'reviewed_by' => auth()->user()?->clinicStaff?->id]
                : ['reviewed_at' => null, 'reviewed_by' => null]);

            return $document;
        });

        if (! $document) {
            return response()->json(['message' => 'No document has been uploaded for this test yet.'], 422);
        }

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
        // Lock the record before reading review state, the same row lock
        // patient replacement and deletion take, so clearance never decides
        // on documents a patient is replacing or deleting at that moment.
        // Rules and responses are unchanged.
        $cleared = DB::transaction(function () use ($apeRecord): ?ApeRecord {
            $record = ApeRecord::query()->lockForUpdate()->findOrFail($apeRecord->id);
            $record->load('requiredTests.document');

            if (! $record->canBeCleared()) {
                return null;
            }

            $old = $record->status;

            $record->update([
                'status' => ApeRecord::STATUS_CLEARED,
                'cleared_at' => now(),
                'cleared_by' => auth()->user()?->clinicStaff?->id,
            ]);

            Audit::record(AuditLog::APE_CLEARED, $record, ['status' => [$old, ApeRecord::STATUS_CLEARED]]);

            return $record;
        });

        if ($cleared === null) {
            return response()->json(['message' => 'Every required test must be uploaded and reviewed before clearance.'], 422);
        }

        return response()->json(['status' => $cleared->status, 'cleared_at' => $cleared->cleared_at->toIso8601String()]);
    }

    public function downloadDocument(ApeDocument $apeDocument)
    {
        return $this->documentStorage->response($apeDocument);
    }

    public function deleteDocument(ApeDocument $apeDocument): JsonResponse
    {
        // Same lock order as clearance, review and patient deletion: parent
        // record, then document, both re-read inside one transaction. A
        // clearance or review in flight either commits first (and refuses
        // this) or waits until this delete commits. The row is deleted before
        // the file so a storage failure rolls the row back with the file
        // intact. Reviewed evidence is never deleted directly; staff un-mark
        // the review first, which is a deliberate step.
        $deleted = DB::transaction(function () use ($apeDocument): ApeDocument {
            $record = ApeRecord::query()->lockForUpdate()->findOrFail($apeDocument->requiredTest->ape_record_id);
            $document = ApeDocument::query()->lockForUpdate()->findOrFail($apeDocument->id);

            if ($record->status === ApeRecord::STATUS_CLEARED) {
                throw ValidationException::withMessages([
                    'document' => 'This Annual Physical Exam has already been cleared, so its documents can no longer be deleted.',
                ]);
            }

            if ($document->isReviewed()) {
                throw ValidationException::withMessages([
                    'document' => 'This document has already been reviewed. Un-mark the review first if it needs to be removed.',
                ]);
            }

            $document->delete();
            $this->documentStorage->deleteOrFail($document);

            return $document;
        });

        Audit::record(AuditLog::APE_DOCUMENT_DELETED, $deleted, [
            'by' => 'clinic_staff',
            'ape_record_id' => $deleted->requiredTest->ape_record_id,
        ]);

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

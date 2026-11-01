<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ApeComplianceController extends Controller
{
    use ResolvesPatient;

    public function __construct(
        private readonly ApeRecordProvisioner $provisioner,
        private readonly ApeDocumentUploader $uploader,
        private readonly ApeDocumentStorage $documentStorage,
    ) {}

    public function index(Request $request): Response
    {
        $patient = $this->resolvePatient($request);
        abort_unless($this->isApeEligible($patient), 403, 'Annual Physical Exam tracking only applies to employees and student assistants.');

        $record = $patient instanceof Employee
            ? $this->provisioner->forEmployee($patient)
            : $this->provisioner->forStudent($patient);

        $record->load('requiredTests.document');

        $pastRecords = $record->newQuery()
            ->when($patient instanceof Employee, fn ($q) => $q->where('employee_number', $patient->employee_number), fn ($q) => $q->where('student_number', $patient->student_number))
            ->where('id', '!=', $record->id)
            ->orderByDesc('academic_year')
            ->get(['id', 'academic_year', 'status', 'cleared_at']);

        return Inertia::render('Patient/ApeCompliance', [
            ...$this->patientProps($patient),
            'record' => [
                'academic_year' => $record->academic_year,
                'status' => $record->status,
                'cleared_at' => $record->cleared_at?->toIso8601String(),
            ],
            'requiredTests' => $record->requiredTests->map(fn (ApeRequiredTest $test) => [
                'id' => $test->id,
                'test_type' => $test->test_type,
                'label' => $test->label(),
                'document' => $test->document ? [
                    'id' => $test->document->id,
                    'original_filename' => $test->document->original_filename,
                    'mime_type' => $test->document->mime_type,
                    'file_size' => $test->document->file_size,
                    'uploaded_at' => $test->document->uploaded_at?->toIso8601String(),
                    'reviewed_at' => $test->document->reviewed_at?->toIso8601String(),
                ] : null,
            ]),
            'pastRecords' => $pastRecords,
        ]);
    }

    public function uploadDocument(Request $request, ApeRequiredTest $apeRequiredTest): JsonResponse
    {
        $patient = $this->resolvePatient($request);
        abort_unless($this->isApeEligible($patient), 403);
        abort_unless($this->ownsRequiredTest($patient, $apeRequiredTest), 403);

        // Same strategy as deleteDocument(): the parent record is locked and
        // re-read, and the whole replacement (file write, row update with its
        // review reset) runs while that lock is held. Staff clearance takes
        // the same lock before reading review state, so it either finishes
        // first (and this is refused) or waits and sees the reset review.
        $document = DB::transaction(function () use ($request, $patient, $apeRequiredTest): ApeDocument {
            $record = ApeRecord::query()->lockForUpdate()->findOrFail($apeRequiredTest->ape_record_id);

            abort_unless($this->ownsRecord($patient, $record), 403);
            $this->ensureNotCleared($record);

            $request->validate([
                'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            ]);

            return $this->uploader->upload(
                $apeRequiredTest,
                $request->file('file'),
                $patient instanceof Employee ? 'employee' : 'student',
                $patient->getKey(),
            );
        });

        return response()->json([
            'id' => $document->id,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'uploaded_at' => $document->uploaded_at?->toIso8601String(),
        ], 201);
    }

    public function downloadDocument(Request $request, ApeDocument $apeDocument)
    {
        $patient = $this->resolvePatient($request);
        abort_unless($this->ownsRequiredTest($patient, $apeDocument->requiredTest), 403);

        return $this->documentStorage->response($apeDocument);
    }

    public function deleteDocument(Request $request, ApeDocument $apeDocument): JsonResponse
    {
        $patient = $this->resolvePatient($request);

        // The decision and the delete are one transaction over locked, freshly
        // read rows, parent record first and then the document. A staff
        // clearance is an UPDATE of the record row and a staff review an
        // UPDATE of the document row, so each either finishes first (and is
        // seen here) or waits until this delete commits. The route-bound
        // model is only used to find the rows.
        $deleted = DB::transaction(function () use ($patient, $apeDocument): ?ApeDocument {
            $record = ApeRecord::query()->lockForUpdate()->findOrFail($apeDocument->requiredTest->ape_record_id);
            $document = ApeDocument::query()->lockForUpdate()->findOrFail($apeDocument->id);

            abort_unless($this->ownsRecord($patient, $record), 403);
            $this->ensureNotCleared($record);

            // Once the clinic has reviewed it, the file is evidence they relied
            // on. Replacing it stays possible (and resets the review), so a
            // mistake can still be corrected without the evidence just vanishing.
            if ($document->isReviewed()) {
                throw ValidationException::withMessages([
                    'document' => 'The clinic has already reviewed this document, so it can no longer be deleted. You can replace it with a new file instead.',
                ]);
            }

            Storage::disk(config('ape.documents_disk'))->delete($document->file_path);

            return $document->delete() ? $document : null;
        });

        // Only once the delete has committed. Ids and patient type only:
        // never the filename, contents, or the patient's number (the same
        // rule as the privacy-consent event).
        if ($deleted !== null) {
            Audit::record(AuditLog::APE_DOCUMENT_DELETED, $deleted, [
                'by' => 'patient',
                'patient_type' => $patient instanceof Employee ? 'employee' : 'student',
                'ape_record_id' => $deleted->requiredTest->ape_record_id,
            ]);
        }

        return response()->json(['message' => 'Document deleted.']);
    }

    /**
     * A cleared record is the clinic's sign-off on exactly these files, so a
     * patient may neither delete nor replace any of them, in any academic
     * year. Staff-side document actions are not affected.
     */
    private function ensureNotCleared(ApeRecord $record): void
    {
        if ($record->status === ApeRecord::STATUS_CLEARED) {
            throw ValidationException::withMessages([
                'document' => 'This Annual Physical Exam has already been cleared, so its documents can no longer be changed. Please contact the clinic if something needs correcting.',
            ]);
        }
    }

    private function isApeEligible(Student|Employee $patient): bool
    {
        return $patient instanceof Employee || (bool) $patient->is_student_assistant;
    }

    private function ownsRequiredTest(Student|Employee $patient, ApeRequiredTest $requiredTest): bool
    {
        return $this->ownsRecord($patient, $requiredTest->record);
    }

    private function ownsRecord(Student|Employee $patient, ApeRecord $record): bool
    {
        return $patient instanceof Employee
            ? $record->employee_number === $patient->employee_number
            : $record->student_number === $patient->student_number;
    }
}

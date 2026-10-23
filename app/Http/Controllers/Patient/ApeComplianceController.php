<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Models\ApeDocument;
use App\Models\ApeRequiredTest;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Ape\ApeDocumentStorage;
use App\Services\Ape\ApeDocumentUploader;
use App\Services\Ape\ApeRecordProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $document = $this->uploader->upload(
            $apeRequiredTest,
            $request->file('file'),
            $patient instanceof Employee ? 'employee' : 'student',
            $patient->getKey(),
        );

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
        abort_unless($this->ownsRequiredTest($patient, $apeDocument->requiredTest), 403);

        Storage::disk(config('ape.documents_disk'))->delete($apeDocument->file_path);
        $apeDocument->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    private function isApeEligible(Student|Employee $patient): bool
    {
        return $patient instanceof Employee || (bool) $patient->is_student_assistant;
    }

    private function ownsRequiredTest(Student|Employee $patient, ApeRequiredTest $requiredTest): bool
    {
        $record = $requiredTest->record;

        return $patient instanceof Employee
            ? $record->employee_number === $patient->employee_number
            : $record->student_number === $patient->student_number;
    }
}

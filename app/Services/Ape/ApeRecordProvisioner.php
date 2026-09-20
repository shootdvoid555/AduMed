<?php

namespace App\Services\Ape;

use App\Models\ApeRecord;
use App\Models\ApeRequiredTest;
use App\Models\Employee;
use App\Models\Student;
use App\Support\AcademicYear;
use Illuminate\Support\Facades\DB;

/**
 * Creates the current academic year's APE record for an eligible patient the
 * first time anyone (the patient or a reviewing physician/director) needs
 * it, seeded with that patient type's baseline required tests. The staff-side
 * list itself never calls this — it reads straight from Employee/Student so
 * every eligible patient appears there whether or not a record exists yet.
 */
class ApeRecordProvisioner
{
    public function forStudent(Student $student): ApeRecord
    {
        return $this->provision(
            match: ['student_number' => $student->student_number, 'academic_year' => AcademicYear::current()],
            department: $student->student_assistant_department,
            defaultTests: ApeRequiredTest::DEFAULT_TEST_TYPES_STUDENT_ASSISTANT,
        );
    }

    public function forEmployee(Employee $employee): ApeRecord
    {
        return $this->provision(
            match: ['employee_number' => $employee->employee_number, 'academic_year' => AcademicYear::current()],
            department: $employee->department?->name,
            defaultTests: ApeRequiredTest::DEFAULT_TEST_TYPES_EMPLOYEE,
        );
    }

    /**
     * @param  array<string, mixed>  $match
     * @param  string[]  $defaultTests
     */
    private function provision(array $match, ?string $department, array $defaultTests): ApeRecord
    {
        return DB::transaction(function () use ($match, $department, $defaultTests) {
            $record = ApeRecord::query()->lockForUpdate()->firstOrCreate($match, [
                'department' => $department,
                'status' => ApeRecord::STATUS_PENDING,
            ]);

            if ($record->wasRecentlyCreated) {
                foreach ($defaultTests as $testType) {
                    ApeRequiredTest::create([
                        'ape_record_id' => $record->id,
                        'test_type' => $testType,
                        'is_default' => true,
                    ]);
                }
            }

            return $record;
        });
    }
}

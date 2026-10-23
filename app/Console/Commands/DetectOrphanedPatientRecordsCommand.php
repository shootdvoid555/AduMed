<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every ape_records/student_appointments/patient_medical_infos/dental_records/
 * dispensing_records row has a cascadeOnDelete FK to employees/students, so a
 * dangling employee_number/student_number should be structurally impossible.
 * patient_password_reset_codes is the one table that references a patient by
 * number without a FK. This command is read-only — it exists so staff have a
 * repeatable way to check for orphaned references (e.g. after a data import
 * or restore) before they ever reach a page that assumes the account exists.
 */
class DetectOrphanedPatientRecordsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'patients:detect-orphaned';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Find employee_number/student_number values referenced by dependent records but missing from employees/students.';

    /**
     * @var array<string, array{column: string, type: string}>
     */
    private const SOURCES = [
        'ape_records' => ['student_number', 'employee_number'],
        'student_appointments' => ['student_number', 'employee_number'],
        'patient_medical_infos' => ['student_number', 'employee_number'],
        'dental_records' => ['student_number', 'employee_number'],
        'dispensing_records' => ['student_number', 'employee_number'],
        'patient_password_reset_codes' => ['patient_number'],
    ];

    public function handle(): int
    {
        $orphans = [];

        foreach (self::SOURCES as $table => $columns) {
            foreach ($columns as $column) {
                $type = $column === 'student_number' ? 'student'
                    : ($column === 'employee_number' ? 'employee' : null);

                if ($table === 'patient_password_reset_codes') {
                    $this->collectPasswordResetOrphans($orphans, $table);

                    continue;
                }

                $numbers = DB::table($table)->whereNotNull($column)->distinct()->pluck($column);

                if ($numbers->isEmpty()) {
                    continue;
                }

                $missing = $type === 'student'
                    ? $numbers->diff(Student::query()->whereIn('student_number', $numbers)->pluck('student_number'))
                    : $numbers->diff(Employee::query()->whereIn('employee_number', $numbers)->pluck('employee_number'));

                foreach ($missing as $number) {
                    $orphans[] = ['type' => $type, 'number' => $number, 'found_in' => $table];
                }
            }
        }

        if (empty($orphans)) {
            $this->info('No orphaned patient records found.');

            return self::SUCCESS;
        }

        $this->warn(count($orphans).' orphaned reference(s) found:');
        $this->table(['type', 'number', 'found_in'], $orphans);
        $this->line('Restore these via the existing CSV import (Employee/Student registration) using real roster data — do not fabricate accounts.');

        return self::FAILURE;
    }

    /**
     * @param  array<int, array{type: string, number: int, found_in: string}>  $orphans
     */
    private function collectPasswordResetOrphans(array &$orphans, string $table): void
    {
        $rows = DB::table($table)
            ->select('patient_type', 'patient_number')
            ->distinct()
            ->get();

        $studentNumbers = $rows->where('patient_type', 'student')->pluck('patient_number');
        $employeeNumbers = $rows->where('patient_type', 'employee')->pluck('patient_number');

        $missingStudents = $studentNumbers->isEmpty()
            ? collect()
            : $studentNumbers->diff(Student::query()->whereIn('student_number', $studentNumbers)->pluck('student_number'));

        $missingEmployees = $employeeNumbers->isEmpty()
            ? collect()
            : $employeeNumbers->diff(Employee::query()->whereIn('employee_number', $employeeNumbers)->pluck('employee_number'));

        foreach ($missingStudents as $number) {
            $orphans[] = ['type' => 'student', 'number' => $number, 'found_in' => $table];
        }

        foreach ($missingEmployees as $number) {
            $orphans[] = ['type' => 'employee', 'number' => $number, 'found_in' => $table];
        }
    }
}

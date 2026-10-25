<?php

namespace Database\Seeders;

use App\Models\DispensingRecord;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\Analytics\AnalyticsRefreshService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Removes only what UniversityRosterSeeder and CampusOutbreakDrillSeeder
 * created: rows whose student/employee number falls inside the reserved ID
 * ranges (YYYY60001-69999 students, YYYY600001-699999 employees, years
 * 2023-2026). Everything outside those ranges (real data, the older
 * StudentSeeder/EmployeeSeeder dummy ranges, anything else) is untouched.
 * Rebuilds analytics afterward so the fact/dim tables stop referencing the
 * removed consultations.
 *
 * Run with: php artisan db:seed --class=RosterAndDrillCleanupSeeder
 */
class RosterAndDrillCleanupSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $studentNumbers = Student::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'student_number', UniversityRosterSeeder::STUDENT_SEQ_START, UniversityRosterSeeder::STUDENT_SEQ_END))
            ->pluck('student_number');
        $employeeNumbers = Employee::query()
            ->where(fn ($q) => $this->whereInReservedRanges($q, 'employee_number', UniversityRosterSeeder::EMPLOYEE_SEQ_START, UniversityRosterSeeder::EMPLOYEE_SEQ_END))
            ->pluck('employee_number');

        $dispensingCount = DispensingRecord::query()
            ->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)
            ->count();
        $appointmentCount = StudentAppointment::query()
            ->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)
            ->count();

        // Delete order respects FKs: dispensing records and appointments
        // reference student/employee numbers, so they go first.
        DispensingRecord::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();
        StudentAppointment::query()->whereIn('student_number', $studentNumbers)->orWhereIn('employee_number', $employeeNumbers)->delete();

        $studentCount = Student::query()->whereIn('student_number', $studentNumbers)->delete();
        $employeeCount = Employee::query()->whereIn('employee_number', $employeeNumbers)->delete();

        $processed = app(AnalyticsRefreshService::class)->rebuild();

        $this->command?->info('Roster and drill data removed (reserved ranges only).');
        $this->command?->table(['Table', 'Deleted'], [
            ['students', $studentCount],
            ['employees', $employeeCount],
            ['student_appointments', $appointmentCount],
            ['dispensing_records', $dispensingCount],
        ]);
        $this->command?->info("Analytics rebuilt, {$processed} remaining patients processed.");
    }

    /** Same reserved-range match UniversityRosterSeeder/CampusOutbreakDrillSeeder use. */
    private function whereInReservedRanges($query, string $column, int $seqStart, int $seqEnd)
    {
        foreach (UniversityRosterSeeder::YEARS as $year) {
            $query->orWhereBetween($column, [(int) ($year.$seqStart), (int) ($year.$seqEnd)]);
        }

        return $query;
    }
}

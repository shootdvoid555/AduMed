<?php

namespace App\Services\Reports\Definitions;

use App\Models\ApeRecord;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Reports\ReportDefinition;
use App\Support\AcademicYear;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ApeCompliance implements ReportDefinition
{
    public function key(): string
    {
        return 'ape-compliance';
    }

    public function title(): string
    {
        return 'APE (Annual Physical Exam) Compliance Report';
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'college', 'label' => 'College / Department'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'passed', 'label' => 'Passed (Cleared)'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $academicYear = $filters['academic_year'] ?? AcademicYear::current();

        $students = Student::where('is_student_assistant', true)
            ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
            ->select('students.student_number', 'students.first_name', 'students.last_name', 'colleges.name as college', DB::raw("'S' as kind"));
        $employees = Employee::leftJoin('departments', 'departments.id', '=', 'employees.department_id')->select(
            DB::raw('employees.employee_number as student_number'),
            DB::raw('employees.first_name'),
            DB::raw('employees.last_name'),
            DB::raw('departments.name as college'),
            DB::raw("'E' as kind"),
        );

        $population = $students->unionAll($employees)->get();

        if (! empty($filters['college'])) {
            $population = $population->filter(fn ($p) => $p->college === $filters['college']);
        }

        $apeRecords = ApeRecord::where('academic_year', $academicYear)
            ->with('requiredTests.document')
            ->get()
            ->keyBy(fn (ApeRecord $r) => ($r->student_number !== null ? 'S:'.$r->student_number : 'E:'.$r->employee_number).'-'.$r->academic_year);

        return $population->map(function ($person) use ($apeRecords, $academicYear) {
            $key = $person->kind.':'.$person->student_number.'-'.$academicYear;
            $record = $apeRecords->get($key);

            return [
                'name' => $person->first_name.' '.$person->last_name,
                'college' => $person->college,
                'status' => $record?->status ?? 'not_started',
                'passed' => $record && $record->status === 'cleared' ? 'Yes' : 'No',
            ];
        })->when(
            ! empty($filters['compliance_status']),
            // "not_started" counts as pending — the person simply hasn't cleared yet.
            fn ($rows) => $rows->filter(fn ($row) => $filters['compliance_status'] === 'cleared'
                ? $row['status'] === 'cleared'
                : $row['status'] !== 'cleared'),
        )->sortBy('college')->values();
    }
}

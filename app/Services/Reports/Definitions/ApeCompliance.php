<?php

namespace App\Services\Reports\Definitions;

use App\Models\ApeRecord;
use App\Models\College;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Reports\Definitions\Concerns\NoCompare;
use App\Services\Reports\ReportDefinition;
use App\Support\AcademicYear;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

final class ApeCompliance implements ReportDefinition
{
    use NoCompare;

    public const PERSON_TYPES = ['students', 'student_assistants', 'employees'];

    public function key(): string
    {
        return 'ape-compliance';
    }

    public function title(): string
    {
        return 'Annual Physical Exam Compliance Report';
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
        $personType = $this->personType($filters);
        $academicYear = $filters['academic_year'] ?? AcademicYear::current();

        $population = $this->population($personType);

        if (! empty($filters['unit'])) {
            $population = $population->filter(fn ($p) => $p->unit === $filters['unit']);
        }

        $apeRecords = $this->apeRecords($academicYear);

        return $population->map(function ($person) use ($apeRecords, $academicYear) {
            $record = $apeRecords->get($person->kind.':'.$person->number.'-'.$academicYear);

            return [
                'name' => $person->name,
                'college' => $person->unit,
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

    /** The dropdown label for the summary table's first column, per person type. */
    public function summaryColumns(string $personType): array
    {
        $label = match ($personType) {
            'student_assistants' => 'Assigned Department',
            'employees' => 'Department / Office',
            default => 'College',
        };

        return [
            ['key' => 'unit', 'label' => $label],
            ['key' => 'total_registered', 'label' => 'Total Registered', 'align' => 'right'],
            ['key' => 'with_record', 'label' => 'With APE Record', 'align' => 'right'],
            ['key' => 'cleared', 'label' => 'Cleared', 'align' => 'right'],
            ['key' => 'pending', 'label' => 'Pending', 'align' => 'right'],
            ['key' => 'compliance_pct', 'label' => 'Compliance %', 'align' => 'right'],
        ];
    }

    /** One row per unit (college, assigned department, or department), plus a Total row. */
    public function summaryRows(array $filters): Collection
    {
        $personType = $this->personType($filters);
        $academicYear = $filters['academic_year'] ?? AcademicYear::current();

        $population = $this->population($personType);
        $apeRecords = $this->apeRecords($academicYear);

        $rows = $population->groupBy('unit')->map(function (Collection $group, string $unit) use ($apeRecords, $academicYear) {
            return $this->summaryRow($unit, $group, $apeRecords, $academicYear);
        })->sortBy('unit')->values();

        $total = $rows->reduce(function (array $carry, array $row) {
            $carry['total_registered'] += $row['total_registered'];
            $carry['with_record'] += $row['with_record'];
            $carry['cleared'] += $row['cleared'];
            $carry['pending'] += $row['pending'];

            return $carry;
        }, ['unit' => 'Total', 'total_registered' => 0, 'with_record' => 0, 'cleared' => 0, 'pending' => 0]);
        $total['compliance_pct'] = $this->compliancePercentage($total['cleared'], $total['total_registered']);

        return $rows->push($total);
    }

    private function summaryRow(string $unit, Collection $group, Collection $apeRecords, string $academicYear): array
    {
        $totalRegistered = $group->count();
        $withRecord = 0;
        $cleared = 0;

        foreach ($group as $person) {
            $record = $apeRecords->get($person->kind.':'.$person->number.'-'.$academicYear);

            if ($record) {
                $withRecord++;

                if ($record->status === 'cleared') {
                    $cleared++;
                }
            }
        }

        return [
            'unit' => $unit,
            'total_registered' => $totalRegistered,
            'with_record' => $withRecord,
            'cleared' => $cleared,
            // "not_started" (no record at all) counts as pending, same rule as the detail table.
            'pending' => $totalRegistered - $cleared,
            'compliance_pct' => $this->compliancePercentage($cleared, $totalRegistered),
        ];
    }

    private function compliancePercentage(int $cleared, int $total): float
    {
        return $total > 0 ? round($cleared / $total * 100, 1) : 0.0;
    }

    /** Unit dropdown options for the given person type, built server-side so the client never decides what is allowed. */
    public function unitOptions(string $personType): array
    {
        return match ($personType) {
            // Same office masterlist as Employee Registration, plus any legacy
            // value a student assistant still holds so they stay filterable.
            'student_assistants' => Department::active()->pluck('name')
                ->merge(
                    Student::where('is_student_assistant', true)->where('is_active', true)
                        ->whereNotNull('student_assistant_department')->where('student_assistant_department', '!=', '')
                        ->distinct()->pluck('student_assistant_department'),
                )
                ->unique()->sort()->values()->all(),
            // Active offices, plus a retired one an active employee is still
            // assigned to, so every employee's office can be selected.
            'employees' => Department::query()
                ->where('is_active', true)
                ->orWhereIn('id', Employee::where('is_active', true)->whereNotNull('department_id')->select('department_id'))
                ->orderBy('name')->pluck('name')->all(),
            default => College::active()->orderBy('name')->pluck('name')->all(),
        };
    }

    private function personType(array $filters): string
    {
        $type = $filters['person_type'] ?? 'students';

        return in_array($type, self::PERSON_TYPES, true) ? $type : 'students';
    }

    /**
     * The active population for a person type, as a flat list of
     * {number, kind: 'S'|'E', name, unit}. "Students" includes student
     * assistants (a student assistant is still a student); "Student
     * Assistants" is the narrower, assistant-only view grouped by their
     * assigned department instead of college.
     */
    private function population(string $personType): Collection
    {
        if ($personType === 'student_assistants') {
            return Student::where('is_student_assistant', true)->where('students.is_active', true)
                ->get(['student_number', 'first_name', 'last_name', 'student_assistant_department'])
                ->map(fn (Student $s) => (object) [
                    'number' => $s->student_number,
                    'kind' => 'S',
                    'name' => trim($s->first_name.' '.$s->last_name),
                    'unit' => $s->student_assistant_department ?: 'Unassigned',
                ]);
        }

        if ($personType === 'employees') {
            return Employee::where('employees.is_active', true)
                ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                ->get(['employees.employee_number', 'employees.first_name', 'employees.last_name', 'departments.name as department_name'])
                ->map(fn ($e) => (object) [
                    'number' => $e->employee_number,
                    'kind' => 'E',
                    'name' => trim($e->first_name.' '.$e->last_name),
                    'unit' => $e->department_name ?? 'Unassigned',
                ]);
        }

        return Student::where('students.is_active', true)
            ->leftJoin('colleges', 'colleges.id', '=', 'students.college_id')
            ->get(['students.student_number', 'students.first_name', 'students.last_name', 'colleges.name as college_name'])
            ->map(fn ($s) => (object) [
                'number' => $s->student_number,
                'kind' => 'S',
                'name' => trim($s->first_name.' '.$s->last_name),
                'unit' => $s->college_name ?? 'Unassigned',
            ]);
    }

    /** academic-year-scoped records keyed "S:123-2026-2027" or "E:456-2026-2027", never mixing student and employee numbers. */
    private function apeRecords(string $academicYear): Collection
    {
        return ApeRecord::where('academic_year', $academicYear)
            ->with('requiredTests.document')
            ->get()
            ->keyBy(fn (ApeRecord $r) => ($r->student_number !== null ? 'S:'.$r->student_number : 'E:'.$r->employee_number).'-'.$r->academic_year);
    }
}

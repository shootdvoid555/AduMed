<?php

namespace App\Services\Reports\Definitions;

use App\Models\StudentAppointment;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

final class PatientDemographics implements ReportDefinition
{
    public function key(): string
    {
        return 'patient-demographics';
    }

    public function title(): string
    {
        return 'Patient Demographics by College';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'college', 'label' => 'College or Office'],
            ['key' => 'unique_patients', 'label' => 'Unique Patients', 'align' => 'right'],
            ['key' => 'total', 'label' => 'Total Appointments', 'align' => 'right', 'total' => true],
            ['key' => 'completed', 'label' => 'Completed', 'align' => 'right', 'total' => true],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'align' => 'right', 'total' => true],
            ['key' => 'missed', 'label' => 'Missed', 'align' => 'right', 'total' => true],
            ['key' => 'percentage', 'label' => 'Share %', 'align' => 'right'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $appointments = StudentAppointment::query()
            ->inReportRange($range)
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->with(['student.college', 'employee.department'])
            ->get()
            ->groupBy(fn (StudentAppointment $a) => $a->student?->college?->name
                ?? $a->employee?->department?->name
                ?? 'Unknown');

        $total = $appointments->sum(fn ($group) => $group->count());

        return $appointments->map(function (Collection $group, string $unit) use ($total) {
            $by = $group->countBy(fn (StudentAppointment $a) => StudentAppointment::reportBucket($a));

            return [
                'college' => $unit,
                'unique_patients' => $group->map(fn (StudentAppointment $a) => $a->student_number ?? $a->employee_number)->filter()->unique()->count(),
                'total' => $group->count(),
                'completed' => $by['completed'] ?? 0,
                'cancelled' => $by['cancelled'] ?? 0,
                'missed' => $by['missed'] ?? 0,
                'percentage' => $total > 0 ? round($group->count() / $total * 100, 2) : 0,
            ];
        })->sortByDesc('total')->values();
    }

    public function supportsCompare(): bool
    {
        return true;
    }

    public function compareKey(): string
    {
        return 'college';
    }

    public function compareValue(): string
    {
        return 'total';
    }

    public function comparesMainTable(): bool
    {
        return true;
    }

    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        return $this->rows($filters, $range, $clinicId);
    }
}

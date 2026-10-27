<?php

namespace App\Services\Reports\Definitions;

use App\Models\Clinic;
use App\Models\StudentAppointment;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

/**
 * student_appointments has no provider column, so per-provider counts cannot
 * be derived from appointments yet. Grouped by clinic and service instead,
 * until completed_by (added in the audit-trail PR) lets a per-staff table
 * be built on top of this.
 */
final class ProviderUtilization implements ReportDefinition
{
    public function key(): string
    {
        return 'provider-utilization';
    }

    public function title(): string
    {
        return 'Provider Service Utilization';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'clinic', 'label' => 'Clinic'],
            ['key' => 'service', 'label' => 'Service'],
            ['key' => 'total', 'label' => 'Total Booked', 'align' => 'right', 'total' => true],
            ['key' => 'completed', 'label' => 'Completed', 'align' => 'right', 'total' => true],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'align' => 'right', 'total' => true],
            ['key' => 'missed', 'label' => 'Missed', 'align' => 'right', 'total' => true],
            ['key' => 'completion_rate', 'label' => 'Completion Rate (%)', 'align' => 'right'],
            ['key' => 'no_show_rate', 'label' => 'No-show Rate (%)', 'align' => 'right'],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $dental = StudentAppointment::DENTAL_SERVICE_TYPES;
        $clinicNames = Clinic::pluck('name', 'id');
        $rows = collect();

        foreach (['Physician' => false, 'Dentist' => true] as $service => $isDental) {
            $appointments = StudentAppointment::query()
                ->inReportRange($range)
                ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
                ->when(
                    $isDental,
                    fn ($q) => $q->whereIn('appointment_type', $dental),
                    fn ($q) => $q->whereNotIn('appointment_type', $dental),
                )
                ->get(['id', 'clinic_id', 'status', 'scheduled_at', 'appointment_type'])
                ->groupBy('clinic_id');

            foreach ($appointments as $appointmentClinicId => $group) {
                $by = $group->countBy(fn (StudentAppointment $a) => StudentAppointment::reportBucket($a));
                $total = $group->count();

                $rows->push([
                    'clinic' => $clinicNames->get($appointmentClinicId, 'Unknown'),
                    'service' => $service,
                    'total' => $total,
                    'completed' => $by['completed'] ?? 0,
                    'cancelled' => $by['cancelled'] ?? 0,
                    'missed' => $by['missed'] ?? 0,
                    'completion_rate' => $total > 0 ? round(($by['completed'] ?? 0) / $total * 100, 2) : 0,
                    'no_show_rate' => $total > 0 ? round(($by['missed'] ?? 0) / $total * 100, 2) : 0,
                ]);
            }
        }

        return $rows->sortByDesc('total')->values();
    }
}

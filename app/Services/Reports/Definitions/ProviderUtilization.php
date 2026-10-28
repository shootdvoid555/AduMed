<?php

namespace App\Services\Reports\Definitions;

use App\Models\Clinic;
use App\Models\StudentAppointment;
use App\Services\Reports\ReportDefinition;
use App\Support\Rbac\Role;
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
        return 'Provider Utilization';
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

    public function supportsCompare(): bool
    {
        return true;
    }

    public function compareKey(): string
    {
        return 'staff';
    }

    public function compareValue(): string
    {
        return 'completed';
    }

    /**
     * The main clinic+service table never switches shape; only the by-staff
     * section (compareRows() below) is compared. Comparing the main table
     * would need grouping by service across clinics, which this report
     * never asked for and which would silently drop rows when two clinics
     * share a service in the same period.
     */
    public function comparesMainTable(): bool
    {
        return false;
    }

    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        return $this->byStaff($filters, $range, $clinicId);
    }

    /** @return list<array{key: string, label: string, align?: string}> */
    public function byStaffColumns(): array
    {
        return [
            ['key' => 'staff', 'label' => 'Staff'],
            ['key' => 'role', 'label' => 'Role'],
            ['key' => 'clinic', 'label' => 'Clinic'],
            ['key' => 'completed', 'label' => 'Completed', 'align' => 'right'],
            ['key' => 'share_pct', 'label' => 'Share of Clinic Completed (%)', 'align' => 'right'],
        ];
    }

    /**
     * Completed appointments grouped by the staff member who completed them
     * (student_appointments.completed_by, added in the audit-trail PR).
     * Appointments completed before that column existed have no completed_by
     * and are grouped under "Not recorded", per the audit trail PR's own note.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function byStaff(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $clinicNames = Clinic::pluck('name', 'id');

        $appointments = StudentAppointment::query()
            ->inReportRange($range)
            ->where('status', 'completed')
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->with('completedBy.user')
            ->get(['id', 'clinic_id', 'completed_by']);

        $completedPerClinic = $appointments->countBy('clinic_id');

        return $appointments
            ->groupBy(fn (StudentAppointment $a) => $a->completed_by ?? 'unrecorded')
            ->map(function (Collection $group) use ($clinicNames, $completedPerClinic) {
                $staff = $group->first()->completedBy;
                $appointmentClinicId = $group->first()->clinic_id;
                $completed = $group->count();
                $clinicTotal = $completedPerClinic->get($appointmentClinicId) ?? 0;

                return [
                    'staff' => $staff?->user?->name ?? 'Not recorded',
                    'role' => $staff ? (Role::LABELS[$staff->role] ?? ucfirst((string) $staff->role)) : '',
                    'clinic' => $clinicNames->get($appointmentClinicId, 'Unknown'),
                    'completed' => $completed,
                    'share_pct' => $clinicTotal > 0 ? round($completed / $clinicTotal * 100, 1) : 0,
                ];
            })
            ->sortByDesc('completed')
            ->values();
    }
}

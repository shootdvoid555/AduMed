<?php

namespace App\Services\Reports\Definitions;

use App\Models\StudentAppointment;
use App\Services\Reports\ReportDefinition;
use App\Support\Reports\ReportRange;
use Illuminate\Support\Collection;

final class FootTraffic implements ReportDefinition
{
    public function key(): string
    {
        return 'foot-traffic';
    }

    public function title(): string
    {
        return 'Daily Clinic Foot Traffic';
    }

    public function usesDateRange(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'total', 'label' => 'Total Booked', 'align' => 'right', 'total' => true],
            ['key' => 'completed', 'label' => 'Completed', 'align' => 'right', 'total' => true],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'align' => 'right', 'total' => true],
            ['key' => 'missed', 'label' => 'Missed', 'align' => 'right', 'total' => true],
            ['key' => 'rejected', 'label' => 'Rejected', 'align' => 'right', 'total' => true],
            ['key' => 'other', 'label' => 'Pending / Upcoming', 'align' => 'right', 'total' => true],
        ];
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        return StudentAppointment::query()
            ->inReportRange($range)
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->get(['id', 'status', 'scheduled_at', 'appointment_date', 'created_at'])
            ->groupBy(fn (StudentAppointment $a) => $a->reportDate()->toDateString())
            ->map(function (Collection $day, string $date) {
                $by = $day->countBy(fn (StudentAppointment $a) => StudentAppointment::reportBucket($a));

                return [
                    'date' => $date,
                    'total' => $day->count(),
                    'completed' => $by['completed'] ?? 0,
                    'cancelled' => $by['cancelled'] ?? 0,
                    'missed' => $by['missed'] ?? 0,
                    'rejected' => $by['rejected'] ?? 0,
                    'other' => $by['other'] ?? 0,
                ];
            })
            ->sortByDesc('date')
            ->values();
    }
}

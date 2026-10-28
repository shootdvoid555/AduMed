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

    /** Columns depend on the source view: the All view adds an Online/Walk-in split. */
    public function columns(array $filters = []): array
    {
        $source = $filters['source'] ?? 'all';

        $columns = [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'total', 'label' => 'Total Booked', 'align' => 'right', 'total' => true],
        ];

        if ($source === 'all') {
            $columns[] = ['key' => 'online', 'label' => 'Online', 'align' => 'right', 'total' => true];
            $columns[] = ['key' => 'walk_in', 'label' => 'Walk-in', 'align' => 'right', 'total' => true];
        }

        $columns[] = ['key' => 'completed', 'label' => 'Completed', 'align' => 'right', 'total' => true];
        $columns[] = ['key' => 'cancelled', 'label' => 'Cancelled', 'align' => 'right', 'total' => true];
        $columns[] = ['key' => 'missed', 'label' => 'Missed', 'align' => 'right', 'total' => true];

        // Walk-ins are only ever created already completed (see ClinicalTriageController),
        // so these two columns are always zero for them; hide them in that view only.
        if ($source !== 'walk_in') {
            $columns[] = ['key' => 'rejected', 'label' => 'Rejected', 'align' => 'right', 'total' => true];
            $columns[] = ['key' => 'other', 'label' => 'Pending / Upcoming', 'align' => 'right', 'total' => true];
        }

        return $columns;
    }

    public function rows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        if (! $range) {
            return collect();
        }

        $source = $filters['source'] ?? 'all';

        return StudentAppointment::query()
            ->inReportRange($range)
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->when($source !== 'all', fn ($q) => $q->where('source', $source))
            ->get(['id', 'status', 'source', 'scheduled_at', 'appointment_date', 'created_at'])
            ->groupBy(fn (StudentAppointment $a) => $a->reportDate()->toDateString())
            ->map(function (Collection $day, string $date) use ($source) {
                $by = $day->countBy(fn (StudentAppointment $a) => StudentAppointment::reportBucket($a));

                $row = [
                    'date' => $date,
                    'total' => $day->count(),
                ];

                if ($source === 'all') {
                    // Anything other than the two known sources (or empty) counts as online,
                    // so the split always adds back up to the total.
                    $row['online'] = $day->filter(fn (StudentAppointment $a) => $a->source !== StudentAppointment::SOURCE_WALK_IN)->count();
                    $row['walk_in'] = $day->filter(fn (StudentAppointment $a) => $a->source === StudentAppointment::SOURCE_WALK_IN)->count();
                }

                $row['completed'] = $by['completed'] ?? 0;
                $row['cancelled'] = $by['cancelled'] ?? 0;
                $row['missed'] = $by['missed'] ?? 0;

                if ($source !== 'walk_in') {
                    $row['rejected'] = $by['rejected'] ?? 0;
                    $row['other'] = $by['other'] ?? 0;
                }

                return $row;
            })
            ->sortByDesc('date')
            ->values();
    }

    public function supportsCompare(): bool
    {
        return true;
    }

    public function compareKey(): string
    {
        return 'bucket';
    }

    public function compareValue(): string
    {
        return 'total';
    }

    public function comparesMainTable(): bool
    {
        return true;
    }

    /**
     * rows() is per date, and merging by date is not meaningful across two
     * different periods, so compare instead sums each status-bucket column
     * (whichever the current source filter includes) across the whole range
     * into one row per bucket.
     */
    public function compareRows(array $filters, ?ReportRange $range, ?int $clinicId): Collection
    {
        $rows = $this->rows($filters, $range, $clinicId);

        return collect($this->columns($filters))
            ->filter(fn (array $c) => $c['key'] !== 'date')
            ->map(fn (array $c) => [
                'bucket' => $c['label'],
                'total' => $rows->sum($c['key']),
            ])
            ->values();
    }
}

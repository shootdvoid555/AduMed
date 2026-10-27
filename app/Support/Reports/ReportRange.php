<?php

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

/**
 * One date range for every report. Always whole days in the app timezone.
 * Accepts "2026-09-04" and also old links such as "2026-09-03T16:00:00.000000Z".
 */
final class ReportRange
{
    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public static function fromInput(?string $start, ?string $end): ?self
    {
        if (! $start || ! $end) {
            return null;
        }

        $tz = config('app.timezone');

        return new self(
            CarbonImmutable::parse($start)->setTimezone($tz)->startOfDay(),
            CarbonImmutable::parse($end)->setTimezone($tz)->endOfDay(),
        );
    }

    public function days(): int
    {
        return (int) $this->start->startOfDay()->diffInDays($this->end->startOfDay()) + 1;
    }

    /** "Sep 4, 2026 to Dec 12, 2026" */
    public function label(): string
    {
        return $this->start->format('M j, Y').' to '.$this->end->format('M j, Y');
    }

    /** Same length, immediately before this range. */
    public function previousPeriod(): self
    {
        $end = $this->start->subDay()->endOfDay();

        return new self($end->subDays($this->days() - 1)->startOfDay(), $end);
    }

    public function previousMonth(): self
    {
        return new self(
            $this->start->subMonthNoOverflow()->startOfDay(),
            $this->end->subMonthNoOverflow()->endOfDay(),
        );
    }

    public function sameDatesLastYear(): self
    {
        return new self($this->start->subYear()->startOfDay(), $this->end->subYear()->endOfDay());
    }

    /** Plain Y-m-d values for links, exports and audit logs. */
    public function toQuery(): array
    {
        return ['start_date' => $this->start->toDateString(), 'end_date' => $this->end->toDateString()];
    }
}

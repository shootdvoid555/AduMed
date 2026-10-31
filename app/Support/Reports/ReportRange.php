<?php

namespace App\Support\Reports;

use App\Models\AcademicTerm;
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

    /** Same dates one year earlier. 29 Feb clamps to 28 Feb when last year was not a leap year. */
    public function sameDatesLastYear(): self
    {
        return new self($this->start->subYearNoOverflow()->startOfDay(), $this->end->subYearNoOverflow()->endOfDay());
    }

    /**
     * The academic term with the same semester, one school year earlier than
     * whichever term contains this range. Null if this range falls outside
     * every term, or no term matches that semester one school year back.
     */
    public function sameSemesterLastSchoolYear(): ?self
    {
        $term = AcademicTerm::query()
            ->whereDate('start_date', '<=', $this->start)
            ->whereDate('end_date', '>=', $this->end)
            ->first();

        if (! $term || ! preg_match('/^(\d{4})-(\d{4})$/', $term->school_year, $m)) {
            return null;
        }

        $previousSchoolYear = ((int) $m[1] - 1).'-'.((int) $m[2] - 1);

        $previousTerm = AcademicTerm::query()
            ->where('semester', $term->semester)
            ->where('school_year', $previousSchoolYear)
            ->first();

        if (! $previousTerm) {
            return null;
        }

        return new self(
            CarbonImmutable::parse($previousTerm->start_date)->startOfDay(),
            CarbonImmutable::parse($previousTerm->end_date)->endOfDay(),
        );
    }

    /** Plain Y-m-d values for links, exports and audit logs. */
    public function toQuery(): array
    {
        return ['start_date' => $this->start->toDateString(), 'end_date' => $this->end->toDateString()];
    }

    /** Whether any day is shared between this range and the other. */
    public function overlaps(self $other): bool
    {
        return $this->start->lte($other->end) && $other->start->lte($this->end);
    }

    /** From the start of today through the end of today + $days. */
    public static function fromToday(int $days): self
    {
        $start = CarbonImmutable::now(config('app.timezone'))->startOfDay();

        return new self($start, $start->addDays($days)->endOfDay());
    }
}

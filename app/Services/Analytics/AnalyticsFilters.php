<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * One filter set shared by every dashboard widget and drill-through list.
 * Different filters combine with AND; several values inside one filter with OR.
 */
final class AnalyticsFilters
{
    public const DAY_OPTIONS = [3, 7, 14, 30];

    public const DEFAULT_DAYS = 7;

    public const SOURCES = ['online', 'walk_in'];

    public const TYPES = ['student', 'employee'];

    /**
     * @param  array<int, int>  $units  affiliation keys, used by drill-through links for units without a live id
     * @param  array<int, int>  $colleges  colleges.id (students)
     * @param  array<int, int>  $departments  departments.id (employees)
     * @param  array<int, string>  $symptoms  symptom names, matched on the normalized name
     * @param  array<int, int>  $branches  branch keys
     * @param  array<int, string>  $sources  online | walk_in
     */
    public function __construct(
        public readonly int $days = self::DEFAULT_DAYS,
        public readonly int $shift = 0,
        public readonly ?string $patientType = null,
        public readonly array $units = [],
        public readonly array $colleges = [],
        public readonly array $departments = [],
        public readonly array $symptoms = [],
        public readonly array $branches = [],
        public readonly array $sources = [],
    ) {}

    public static function fromRequest(Request $request): self
    {
        $days = (int) $request->query('days', self::DEFAULT_DAYS);
        $type = $request->query('type');

        return new self(
            days: in_array($days, self::DAY_OPTIONS, true) ? $days : self::DEFAULT_DAYS,
            // 0 is the current window; -1 the window before it, and so on. Never the future.
            shift: min(0, (int) $request->query('shift', 0)),
            patientType: in_array($type, self::TYPES, true) ? $type : null,
            units: self::ints($request->query('unit')),
            colleges: self::ints($request->query('college')),
            departments: self::ints($request->query('department')),
            symptoms: self::symptomNames($request->query('symptom')),
            branches: self::ints($request->query('branch')),
            sources: array_values(array_intersect(self::SOURCES, self::strings($request->query('source')))),
        );
    }

    public function with(array $changes): self
    {
        return new self(
            days: $changes['days'] ?? $this->days,
            shift: $changes['shift'] ?? $this->shift,
            patientType: array_key_exists('patientType', $changes) ? $changes['patientType'] : $this->patientType,
            units: $changes['units'] ?? $this->units,
            colleges: $changes['colleges'] ?? $this->colleges,
            departments: $changes['departments'] ?? $this->departments,
            symptoms: $changes['symptoms'] ?? $this->symptoms,
            branches: $changes['branches'] ?? $this->branches,
            sources: $changes['sources'] ?? $this->sources,
        );
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} inclusive start and end days */
    public function window(): array
    {
        $end = CarbonImmutable::today()->addDays($this->shift * $this->days);

        return [$end->subDays($this->days - 1), $end];
    }

    /** Human label that follows the window, e.g. "last 7 days" or "Oct 5 to Oct 11". */
    public function rangeLabel(): string
    {
        [$start, $end] = $this->window();

        return $this->shift === 0
            ? "last {$this->days} days"
            : $start->format('M j').' to '.$end->format('M j');
    }

    /** @return array<string, mixed> plain query parameters, used for audit logs and links */
    public function toQuery(): array
    {
        return array_filter([
            'days' => $this->days,
            'shift' => $this->shift ?: null,
            'type' => $this->patientType,
            'unit' => $this->units ?: null,
            'college' => $this->colleges ?: null,
            'department' => $this->departments ?: null,
            'symptom' => $this->symptoms ?: null,
            'branch' => $this->branches ?: null,
            'source' => $this->sources ?: null,
        ], fn ($value) => $value !== null);
    }

    /** @return array<int, int> */
    private static function ints(mixed $value): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $value, 'is_numeric'))));
    }

    /** @return array<int, string> distinct, squished, non-empty symptom names (any name; there is no fixed list) */
    private static function symptomNames(mixed $value): array
    {
        $names = [];
        foreach (array_filter((array) $value, 'is_string') as $name) {
            $clean = \Illuminate\Support\Str::squish($name);
            if ($clean !== '' && mb_strlen($clean) <= 100) {
                $names[SymptomNormalizer::normalize($clean)] ??= $clean;
            }
        }

        return array_slice(array_values($names), 0, 50);
    }

    /** @return array<int, string> */
    private static function strings(mixed $value): array
    {
        return array_values(array_unique(array_filter((array) $value, 'is_string')));
    }
}

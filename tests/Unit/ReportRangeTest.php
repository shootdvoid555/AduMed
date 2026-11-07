<?php

use App\Support\Reports\ReportRange;
use Carbon\CarbonImmutable;

// fromInput() reads config('app.timezone'), which needs the app booted —
// no database required, so skip RefreshDatabase (Unit tests don't use it by default).
uses(Tests\TestCase::class);

it('turns plain dates into a whole-day range in the app timezone', function () {
    $range = ReportRange::fromInput('2026-09-04', '2026-12-12');

    expect($range->start->toDateTimeString())->toBe('2026-09-04 00:00:00');
    expect($range->end->toDateTimeString())->toBe('2026-12-12 23:59:59');
    expect($range->start->timezoneName)->toBe('Asia/Manila');
});

it('gives the same range for an old UTC-midnight link', function () {
    $range = ReportRange::fromInput('2026-09-03T16:00:00.000000Z', '2026-12-11T16:00:00.000000Z');

    expect($range->start->toDateTimeString())->toBe('2026-09-04 00:00:00');
    expect($range->end->toDateTimeString())->toBe('2026-12-12 23:59:59');
});

it('compares with the whole previous calendar month, not the same days', function () {
    $range = ReportRange::fromInput('2026-11-01', '2026-11-07');
    $previous = $range->previousMonth();

    expect($previous->start->toDateString())->toBe('2026-10-01');
    expect($previous->end->toDateString())->toBe('2026-10-31');
});

it('uses the month before the range start, including a short February', function () {
    $range = ReportRange::fromInput('2026-03-31', '2026-03-31');
    $previous = $range->previousMonth();

    expect($previous->start->toDateString())->toBe('2026-02-01');
    expect($previous->end->toDateString())->toBe('2026-02-28');
});

it('returns null without both ends of the range', function () {
    expect(ReportRange::fromInput(null, '2026-09-04'))->toBeNull();
    expect(ReportRange::fromInput('2026-09-04', null))->toBeNull();
});

it('serializes to plain Y-m-d query values', function () {
    $range = ReportRange::fromInput('2026-09-03T16:00:00.000000Z', '2026-12-11T16:00:00.000000Z');

    expect($range->toQuery())->toBe(['start_date' => '2026-09-04', 'end_date' => '2026-12-12']);
});

it('shifts the same dates back one year, clamping 29 Feb to 28 Feb', function () {
    $range = ReportRange::fromInput('2026-09-04', '2026-09-10');
    $previous = $range->sameDatesLastYear();

    expect($previous->start->toDateString())->toBe('2025-09-04');
    expect($previous->end->toDateString())->toBe('2025-09-10');

    $leapDay = ReportRange::fromInput('2028-02-29', '2028-02-29');
    expect($leapDay->sameDatesLastYear()->start->toDateString())->toBe('2027-02-28');
});

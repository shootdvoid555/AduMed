<?php

use App\Models\AcademicTerm;
use App\Support\Reports\ReportRange;

it('finds the same semester one school year earlier', function () {
    AcademicTerm::create(['school_year' => '2025-2026', 'semester' => '1st Semester', 'start_date' => '2025-09-04', 'end_date' => '2025-12-12']);
    AcademicTerm::create(['school_year' => '2026-2027', 'semester' => '1st Semester', 'start_date' => '2026-09-04', 'end_date' => '2026-12-12']);

    $range = ReportRange::fromInput('2026-09-10', '2026-10-01');
    $previous = $range->sameSemesterLastSchoolYear();

    expect($previous)->not->toBeNull()
        ->and($previous->start->toDateString())->toBe('2025-09-04')
        ->and($previous->end->toDateString())->toBe('2025-12-12');
});

it('returns null when the current range falls outside every term', function () {
    AcademicTerm::create(['school_year' => '2026-2027', 'semester' => '1st Semester', 'start_date' => '2026-09-04', 'end_date' => '2026-12-12']);

    $range = ReportRange::fromInput('2027-01-01', '2027-01-10');

    expect($range->sameSemesterLastSchoolYear())->toBeNull();
});

it('returns null when no term matches the same semester one school year earlier', function () {
    AcademicTerm::create(['school_year' => '2026-2027', 'semester' => '1st Semester', 'start_date' => '2026-09-04', 'end_date' => '2026-12-12']);

    $range = ReportRange::fromInput('2026-09-10', '2026-10-01');

    expect($range->sameSemesterLastSchoolYear())->toBeNull();
});

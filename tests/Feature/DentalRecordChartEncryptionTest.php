<?php

use App\Models\DentalRecord;
use App\Models\Student;
use Illuminate\Support\Facades\Hash;

/**
 * These tests run on SQLite (per phpunit.xml), which never enforces JSON
 * column-type validity, so the encryption migration's Postgres-specific
 * ALTER COLUMN step no-ops here (see the migration's driver guard) — this
 * file only proves the application-level contract: the model reads and
 * writes chart arrays correctly under the `encrypted:array` cast.
 *
 * The migration's preflight/conversion/verification/rollback behavior is
 * Postgres-specific and was proven separately against a disposable local
 * Postgres container (see the implementation report) — SQLite cannot
 * substitute for that and this file does not claim to cover it.
 */
function dentalRecordStudent(int $number = 910001): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Chart',
        'last_name' => 'Patient',
        'email' => "chart.patient{$number}@example.test",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
    ]);
}

it('round-trips a chart array through the encrypted:array cast', function () {
    $student = dentalRecordStudent();

    $chart = ['11' => ['top' => 'Cleaning', 'left' => null, 'right' => null, 'front' => null, 'back' => null]];

    $record = DentalRecord::create([
        'student_number' => $student->student_number,
        'chart' => $chart,
        'submitted_by' => 'Staff',
    ]);

    $fresh = DentalRecord::find($record->id);

    expect($fresh->chart)->toBe($chart);
});

it('accepts an empty array, which required|array permits', function () {
    $student = dentalRecordStudent(910002);

    $record = DentalRecord::create([
        'student_number' => $student->student_number,
        'chart' => [],
        'submitted_by' => 'Staff',
    ]);

    expect(DentalRecord::find($record->id)->chart)->toBe([]);
});

it('stores the chart as something other than its own plain JSON encoding', function () {
    $student = dentalRecordStudent(910003);

    $chart = ['tooth_11' => 'caries'];

    $record = DentalRecord::create([
        'student_number' => $student->student_number,
        'chart' => $chart,
        'submitted_by' => 'Staff',
    ]);

    $raw = \Illuminate\Support\Facades\DB::table('dental_records')->where('id', $record->id)->value('chart');

    expect($raw)->not->toBe(json_encode($chart));
});

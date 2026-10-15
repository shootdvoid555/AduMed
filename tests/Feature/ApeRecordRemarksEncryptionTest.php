<?php

use App\Models\ApeRecord;
use App\Models\Student;
use App\Support\AcademicYear;
use Illuminate\Support\Facades\DB;

/**
 * Covers app/Models/ApeRecord.php's `remarks` encrypted cast (see
 * database/migrations/2026_10_16_000002_encrypt_ape_records_remarks.php).
 */
function makeApeTestStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
    ]);
}

it('round-trips remarks through the encrypted cast', function () {
    $student = makeApeTestStudent(930001);

    $record = ApeRecord::create([
        'student_number' => $student->student_number,
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_INCOMPLETE,
        'remarks' => 'Missing chest X-ray result.',
    ]);

    $fresh = ApeRecord::find($record->id);

    expect($fresh->remarks)->toBe('Missing chest X-ray result.');
});

it('never stores remarks as plaintext at rest', function () {
    $student = makeApeTestStudent(930002);

    $plaintext = 'Flagged for follow-up due to abnormal result.';

    $record = ApeRecord::create([
        'student_number' => $student->student_number,
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_INCOMPLETE,
        'remarks' => $plaintext,
    ]);

    $raw = DB::table('ape_records')->where('id', $record->id)->first();

    expect($raw->remarks)
        ->not->toBeNull()
        ->not->toBe($plaintext)
        ->and(str_contains((string) $raw->remarks, 'abnormal'))->toBeFalse();
});

it('handles a null remarks value without error', function () {
    $student = makeApeTestStudent(930003);

    $record = ApeRecord::create([
        'student_number' => $student->student_number,
        'academic_year' => AcademicYear::current(),
        'status' => ApeRecord::STATUS_PENDING,
    ]);

    $fresh = ApeRecord::find($record->id);

    expect($fresh->remarks)->toBeNull();

    $raw = DB::table('ape_records')->where('id', $record->id)->first();
    expect($raw->remarks)->toBeNull();
});

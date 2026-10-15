<?php

use App\Models\DispensingRecord;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Covers app/Models/DispensingRecord.php's `notes` (encrypted) and
 * `dispensed_items` (encrypted:array) casts (see
 * database/migrations/2026_10_16_000001_encrypt_dispensing_records_notes_and_items.php).
 */
function makeDispensingTestStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
    ]);
}

it('round-trips notes and dispensed_items through the encrypted casts', function () {
    $student = makeDispensingTestStudent(920001);

    $items = [['id' => 1, 'name' => 'Paracetamol', 'quantity' => 2, 'unit' => 'tablet']];

    $record = DispensingRecord::create([
        'student_number' => $student->student_number,
        'dispensed_by' => 'Nurse Example',
        'dispensed_items' => $items,
        'notes' => 'Patient advised to take with food.',
    ]);

    $fresh = DispensingRecord::find($record->id);

    expect($fresh->notes)->toBe('Patient advised to take with food.')
        ->and($fresh->dispensed_items)->toBe($items);
});

it('never stores notes or dispensed_items as plaintext at rest', function () {
    $student = makeDispensingTestStudent(920002);

    $items = [['id' => 2, 'name' => 'Amoxicillin', 'quantity' => 1, 'unit' => 'box']];
    $note = 'Monitor for allergic reaction.';

    $record = DispensingRecord::create([
        'student_number' => $student->student_number,
        'dispensed_by' => 'Nurse Example',
        'dispensed_items' => $items,
        'notes' => $note,
    ]);

    $raw = DB::table('dispensing_records')->where('id', $record->id)->first();

    expect($raw->notes)
        ->not->toBeNull()
        ->not->toBe($note)
        ->and(str_contains((string) $raw->notes, 'allergic'))->toBeFalse();

    expect($raw->dispensed_items)
        ->not->toBeNull()
        ->and(str_contains((string) $raw->dispensed_items, 'Amoxicillin'))->toBeFalse();
});

it('handles a null notes value without error', function () {
    $student = makeDispensingTestStudent(920003);

    $record = DispensingRecord::create([
        'student_number' => $student->student_number,
        'dispensed_by' => 'Nurse Example',
        'dispensed_items' => [],
    ]);

    $fresh = DispensingRecord::find($record->id);

    expect($fresh->notes)->toBeNull();

    $raw = DB::table('dispensing_records')->where('id', $record->id)->first();
    expect($raw->notes)->toBeNull();
});

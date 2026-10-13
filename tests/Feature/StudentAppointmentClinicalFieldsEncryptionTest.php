<?php

use App\Models\Student;
use App\Models\StudentAppointment;
use App\Services\OutbreakAnalyticsService;
use Illuminate\Support\Facades\DB;

/**
 * Covers app/Models/StudentAppointment.php's encrypted casts for reason,
 * chief_complaint, additional_notes, rejection_note, consultation_vitals,
 * consultation_symptoms, and follow_up_plan (see
 * database/migrations/2026_10_14_000000_encrypt_student_appointments_clinical_fields.php).
 */
function makeEncryptionTestStudent(int $number): Student
{
    return Student::create([
        'student_number' => $number,
        'first_name' => 'Test',
        'last_name' => 'Student '.$number,
        'password' => 'password',
    ]);
}

it('round-trips all seven clinical fields through the encrypted casts', function () {
    $student = makeEncryptionTestStudent(900001);

    $vitals = ['temperature' => '37.5', 'blood_pressure' => '120/80'];
    $symptoms = [['body_region' => 'Respiratory', 'symptoms' => ['Cough', 'Fever']]];
    $followUp = ['instructions' => 'Return in 3 days', 'medication' => 'Paracetamol'];

    $appointment = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'completed',
        'reason' => 'Persistent cough and fever',
        'chief_complaint' => 'Cough, fever for 3 days',
        'additional_notes' => 'Patient reports no known allergies.',
        'rejection_note' => 'Rescheduled at patient request.',
        'consultation_vitals' => $vitals,
        'consultation_symptoms' => $symptoms,
        'follow_up_plan' => $followUp,
    ]);

    $fresh = StudentAppointment::find($appointment->id);

    expect($fresh->reason)->toBe('Persistent cough and fever')
        ->and($fresh->chief_complaint)->toBe('Cough, fever for 3 days')
        ->and($fresh->additional_notes)->toBe('Patient reports no known allergies.')
        ->and($fresh->rejection_note)->toBe('Rescheduled at patient request.')
        ->and($fresh->consultation_vitals)->toBe($vitals)
        ->and($fresh->consultation_symptoms)->toBe($symptoms)
        ->and($fresh->follow_up_plan)->toBe($followUp);
});

it('never stores the seven clinical fields as plaintext at rest', function () {
    $student = makeEncryptionTestStudent(900002);

    $plaintext = [
        'reason' => 'Severe abdominal pain',
        'chief_complaint' => 'Abdominal pain, 2 days',
        'additional_notes' => 'No prior history of similar episodes.',
        'rejection_note' => 'Patient declined offered slot.',
    ];

    $appointment = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'completed',
        ...$plaintext,
        'consultation_vitals' => ['temperature' => '38.2'],
        'consultation_symptoms' => [['body_region' => 'Gastrointestinal', 'symptoms' => ['Pain', 'Nausea']]],
        'follow_up_plan' => ['instructions' => 'Follow up in 1 week'],
    ]);

    $raw = DB::table('student_appointments')->where('id', $appointment->id)->first();

    foreach ($plaintext as $column => $value) {
        expect($raw->{$column})
            ->not->toBeNull()
            ->not->toBe($value)
            ->and(str_contains((string) $raw->{$column}, $value))->toBeFalse();
    }

    foreach (['consultation_vitals', 'consultation_symptoms', 'follow_up_plan'] as $column) {
        expect($raw->{$column})
            ->not->toBeNull()
            ->and(str_contains((string) $raw->{$column}, 'Pain'))->toBeFalse()
            ->and(str_contains((string) $raw->{$column}, 'temperature'))->toBeFalse();
    }
});

it('handles null values in all seven clinical fields without error', function () {
    $student = makeEncryptionTestStudent(900003);

    $appointment = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'pending',
    ]);

    $fresh = StudentAppointment::find($appointment->id);

    expect($fresh->reason)->toBeNull()
        ->and($fresh->chief_complaint)->toBeNull()
        ->and($fresh->additional_notes)->toBeNull()
        ->and($fresh->rejection_note)->toBeNull()
        ->and($fresh->consultation_vitals)->toBeNull()
        ->and($fresh->consultation_symptoms)->toBeNull()
        ->and($fresh->follow_up_plan)->toBeNull();

    $raw = DB::table('student_appointments')->where('id', $appointment->id)->first();

    expect($raw->reason)->toBeNull()
        ->and($raw->chief_complaint)->toBeNull()
        ->and($raw->additional_notes)->toBeNull()
        ->and($raw->rejection_note)->toBeNull()
        ->and($raw->consultation_vitals)->toBeNull()
        ->and($raw->consultation_symptoms)->toBeNull()
        ->and($raw->follow_up_plan)->toBeNull();
});

it('still finds encrypted rows via whereNotNull on rejection_note and follow_up_plan', function () {
    $student = makeEncryptionTestStudent(900004);

    $withNote = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'rejected',
        'rejection_note' => 'No longer needed.',
        'follow_up_plan' => ['instructions' => 'None'],
    ]);

    $withoutNote = StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'pending',
    ]);

    $rejectionNoteIds = StudentAppointment::whereNotNull('rejection_note')->pluck('id');
    $followUpIds = StudentAppointment::whereNotNull('follow_up_plan')->pluck('id');

    expect($rejectionNoteIds)->toContain($withNote->id)
        ->and($rejectionNoteIds)->not->toContain($withoutNote->id)
        ->and($followUpIds)->toContain($withNote->id)
        ->and($followUpIds)->not->toContain($withoutNote->id);
});

it('still extracts symptom labels from encrypted consultation_symptoms via the Eloquent fetch path', function () {
    $student = makeEncryptionTestStudent(900005);

    StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'completed',
        'appointment_date' => now()->subDays(1),
        'consultation_symptoms' => [
            ['body_region' => 'Respiratory', 'symptoms' => ['Cough', 'fever']],
        ],
    ]);

    StudentAppointment::create([
        'student_number' => $student->student_number,
        'status' => 'completed',
        'appointment_date' => now()->subDays(2),
        'consultation_symptoms' => [
            ['body_region' => 'Gastrointestinal', 'symptoms' => ['Nausea']],
        ],
    ]);

    // Mirrors the fetch pattern used by OutbreakAnalyticsService::getConditionTrend()
    // and ReportController::diseaseTrend(): select the encrypted column through
    // the Eloquent builder, then decode/flatten in PHP.
    $labels = StudentAppointment::query()
        ->where('status', 'completed')
        ->select('consultation_symptoms')
        ->get()
        ->flatMap(fn (StudentAppointment $appointment) => OutbreakAnalyticsService::extractSymptomLabels(
            $appointment->consultation_symptoms,
        ))
        ->unique()
        ->values()
        ->all();

    expect($labels)->toEqualCanonicalizing(['Cough', 'Fever', 'Nausea']);
});

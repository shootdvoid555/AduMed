<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Covers App\Casts\EncryptedPhoneCast as wired into
 * app/Models/{User,Student,Employee}.php (see
 * database/migrations/2026_10_16_000003_encrypt_phone_numbers.php). Phone
 * carries no DB unique constraint and is never searched/sorted anywhere in
 * the codebase (confirmed by audit), so — unlike email — no lookup hash
 * sidecar is involved here.
 */
it('normalizes and round-trips phone through the encrypted cast on students', function () {
    $student = Student::create([
        'student_number' => 940001,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => 'password',
        'phone' => '0917 123 4567',
    ]);

    $fresh = Student::find($student->student_number);

    expect($fresh->phone)->toBe('09171234567');
});

it('normalizes and round-trips phone through the encrypted cast on employees', function () {
    $employee = Employee::create([
        'employee_number' => 940002,
        'first_name' => 'Test',
        'last_name' => 'Employee',
        'password' => 'password',
        'phone' => '0917 123 4568',
    ]);

    $fresh = Employee::find($employee->employee_number);

    expect($fresh->phone)->toBe('09171234568');
});

it('normalizes and round-trips phone through the encrypted cast on users', function () {
    $user = User::create([
        'name' => 'Test User',
        'email' => 'phone-encryption-test@example.com',
        'password' => 'password',
        'phone' => '0917 123 4569',
    ]);

    $fresh = User::find($user->id);

    expect($fresh->phone)->toBe('09171234569');
});

it('never stores phone as plaintext at rest', function () {
    $student = Student::create([
        'student_number' => 940003,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => 'password',
        'phone' => '09171234570',
    ]);

    $raw = DB::table('students')->where('student_number', $student->student_number)->first();

    expect($raw->phone)
        ->not->toBeNull()
        ->not->toBe('09171234570')
        ->and(str_contains((string) $raw->phone, '09171234570'))->toBeFalse();
});

it('handles a null phone value without error', function () {
    $student = Student::create([
        'student_number' => 940004,
        'first_name' => 'Test',
        'last_name' => 'Student',
        'password' => 'password',
    ]);

    $fresh = Student::find($student->student_number);

    expect($fresh->phone)->toBeNull();

    $raw = DB::table('students')->where('student_number', $student->student_number)->first();
    expect($raw->phone)->toBeNull();
});

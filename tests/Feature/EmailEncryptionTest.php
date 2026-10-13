<?php

use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use App\Support\EmailHash;
use Illuminate\Support\Facades\DB;

/**
 * Covers App\Casts\EmailCast and App\Support\EmailHash as applied to
 * users/students/employees.email (see
 * database/migrations/2026_10_15_000000_encrypt_email_and_add_lookup_hash.php).
 */
it('round-trips email through the encrypted cast on all three models', function () {
    $user = User::create(['name' => 'Staff One', 'email' => 'staff@example.com', 'password' => 'password']);
    $student = Student::create(['student_number' => 910001, 'first_name' => 'A', 'last_name' => 'B', 'email' => 'student@example.com', 'password' => 'password']);
    $employee = Employee::create(['employee_number' => 9100010001, 'first_name' => 'C', 'last_name' => 'D', 'email' => 'employee@example.com', 'password' => 'password']);

    expect(User::find($user->id)->email)->toBe('staff@example.com')
        ->and(Student::find($student->student_number)->email)->toBe('student@example.com')
        ->and(Employee::find($employee->employee_number)->email)->toBe('employee@example.com');
});

it('never stores email as plaintext at rest, and computes a matching email_hash', function () {
    $user = User::create(['name' => 'Staff Two', 'email' => 'staff2@example.com', 'password' => 'password']);

    $raw = DB::table('users')->where('id', $user->id)->first();

    expect($raw->email)->not->toBeNull()
        ->and($raw->email)->not->toBe('staff2@example.com')
        ->and(str_contains($raw->email, 'staff2'))->toBeFalse()
        ->and($raw->email_hash)->toBe(EmailHash::hash('staff2@example.com'));
});

it('treats null and empty-string email as absent on students/employees (users.email is NOT NULL, unaffected by this change)', function () {
    $student = Student::create(['student_number' => 910002, 'first_name' => 'E', 'last_name' => 'F', 'email' => null, 'password' => 'password']);
    $employee = Employee::create(['employee_number' => 9100020002, 'first_name' => 'G', 'last_name' => 'H', 'email' => '', 'password' => 'password']);

    expect($student->email)->toBeNull()
        ->and($employee->email)->toBeNull();

    $rawStudent = DB::table('students')->where('student_number', $student->student_number)->first();
    $rawEmployee = DB::table('employees')->where('employee_number', $employee->employee_number)->first();

    expect($rawStudent->email)->toBeNull()
        ->and($rawStudent->email_hash)->toBeNull()
        ->and($rawEmployee->email)->toBeNull()
        ->and($rawEmployee->email_hash)->toBeNull();
});

it('hashes deterministically but trims rather than lowercases, matching pre-existing case-sensitive behavior', function () {
    expect(EmailHash::hash('Foo@Example.com'))->toBe(EmailHash::hash('Foo@Example.com'))
        ->and(EmailHash::hash('  Foo@Example.com  '))->toBe(EmailHash::hash('Foo@Example.com'))
        ->and(EmailHash::hash('Foo@Example.com'))->not->toBe(EmailHash::hash('foo@example.com'));
});

it('finds a user by email_hash for login-style lookups', function () {
    $user = User::create(['name' => 'Lookup', 'email' => 'lookup@example.com', 'password' => 'password']);

    $found = User::where('email_hash', EmailHash::hash('lookup@example.com'))->first();

    expect($found?->id)->toBe($user->id);
});

it('re-encrypts with a fresh ciphertext on every write, but email_hash only changes when the address does', function () {
    $user = User::create(['name' => 'Stable', 'email' => 'stable@example.com', 'password' => 'password']);
    $firstRaw = DB::table('users')->where('id', $user->id)->first();

    // Re-assigning the SAME address: EmailCast::set() always re-encrypts
    // with a fresh random IV, so the raw ciphertext changes every time even
    // though the logical value didn't — but email_hash, being deterministic,
    // must stay identical. This is exactly the case that broke
    // isDirty('email') (see ProfileController's switch to isDirty('email_hash')).
    $user->update(['email' => 'stable@example.com']);
    $secondRaw = DB::table('users')->where('id', $user->id)->first();

    expect($secondRaw->email)->not->toBe($firstRaw->email)
        ->and($secondRaw->email_hash)->toBe($firstRaw->email_hash);

    $user->update(['email' => 'changed@example.com']);
    $thirdRaw = DB::table('users')->where('id', $user->id)->first();

    expect($thirdRaw->email_hash)->not->toBe($firstRaw->email_hash)
        ->and($thirdRaw->email_hash)->toBe(EmailHash::hash('changed@example.com'));
});

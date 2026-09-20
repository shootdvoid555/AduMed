<?php

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\UploadedFile;

function registrationPayload(string $type, string $number): array
{
    return [
        'patient_type' => $type,
        "{$type}_number" => $number,
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'birthdate' => '2000-01-01',
        'email' => "p{$number}@example.com",
        'phone' => '09171234567',
    ];
}

it('enforces exact student number length on registration', function (string $number, bool $valid) {
    $response = $this->actingAs(staffUser())->post('/clinical/patients', registrationPayload('student', $number));

    if ($valid) {
        $response->assertSessionDoesntHaveErrors('student_number');
        expect(Student::find((int) $number))->not->toBeNull();
    } else {
        $response->assertSessionHasErrors(['student_number' => 'Student number must be exactly 9 digits.']);
    }
})->with([
    'eight digits' => ['20231112', false],
    'nine digits' => ['202311125', true],
    'ten digits' => ['2023111250', false],
    'letters' => ['20231112a', false],
    'symbols' => ['2023-1112', false],
    'leading zero' => ['012345678', false],
]);

it('enforces exact employee number length on registration', function (string $number, bool $valid) {
    $response = $this->actingAs(staffUser())->post('/clinical/patients', registrationPayload('employee', $number));

    if ($valid) {
        $response->assertSessionDoesntHaveErrors('employee_number');
        expect(Employee::find((int) $number))->not->toBeNull();
    } else {
        $response->assertSessionHasErrors(['employee_number' => 'Employee number must be exactly 10 digits.']);
    }
})->with([
    'nine digits' => ['202311125', false],
    'ten digits' => ['2023111250', true],
    'eleven digits' => ['20231112501', false],
    'letters' => ['202311125x', false],
    'symbols' => ['2023-11125', false],
]);

it('rejects CSV rows with wrong-length numbers and imports valid ones', function () {
    $csv = "student_number,first_name,last_name,email,phone\n"
        ."20231112,A,B,a@example.com,09171234567\n"
        ."202311125,C,D,c@example.com,09171234568\n"
        ."2023111250,E,F,e@example.com,09171234569\n";
    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs(staffUser())
        ->post('/clinical/patients/import/students', ['file' => $file])
        ->assertSessionHas('importResult', fn ($r) => $r['created'] === 1
            && $r['skipped'] === 2
            && $r['errors'][0]['errors'] === ['Student number must be exactly 9 digits.']);

    expect(Student::find(202311125))->not->toBeNull();
});

it('rejects employee CSV rows with wrong-length numbers', function () {
    $csv = "employee_number,first_name,last_name,email,phone\n"
        ."202311125,A,B,a@example.com,09171234567\n"
        ."2023111250,C,D,c@example.com,09171234568\n";
    $file = UploadedFile::fake()->createWithContent('employees.csv', $csv);

    $this->actingAs(staffUser())
        ->post('/clinical/patients/import/employees', ['file' => $file])
        ->assertSessionHas('importResult', fn ($r) => $r['created'] === 1
            && $r['skipped'] === 1
            && $r['errors'][0]['errors'] === ['Employee number must be exactly 10 digits.']);
});

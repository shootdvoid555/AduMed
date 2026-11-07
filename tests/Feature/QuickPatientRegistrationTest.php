<?php

use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

function quickRegisterAs(): User
{
    return staffUser();
}

it('registers a walk-in student with nothing but a number and a name', function () {
    $staff = quickRegisterAs();

    $this->actingAs($staff)->postJson('/clinical/patients/quick', [
        'student_number' => 202311125,
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
    ])->assertCreated()
        ->assertJsonPath('id', 202311125)
        ->assertJsonMissingPath('initial_password')
        ->assertDontSee('delacruz202311125');

    $student = Student::query()->find(202311125);

    // No guessable password: the account stays pending until the patient
    // activates it and sets their own.
    expect($student)->not->toBeNull()
        ->and(Hash::check('delacruz202311125', $student->password))->toBeFalse()
        ->and($student->must_change_password)->toBeTrue()
        ->and(PatientMedicalInfo::query()->where('student_number', 202311125)->exists())->toBeTrue();
});

it('routes a ten-digit number to the employee roster', function () {
    $staff = quickRegisterAs();

    $this->actingAs($staff)->postJson('/clinical/patients/quick', [
        'student_number' => 2023111250,
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
    ])->assertCreated()
        ->assertJsonPath('role', 'Employee');

    expect(Employee::query()->find(2023111250))->not->toBeNull()
        ->and(Student::query()->find(2023111250))->toBeNull()
        ->and(PatientMedicalInfo::query()->where('employee_number', 2023111250)->exists())->toBeTrue();
});

it('sends no activation invite when there is no email or phone to send it to', function () {
    Notification::fake();

    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311126,
        'first_name' => 'Pedro',
        'last_name' => 'Penduko',
    ])->assertCreated();

    Notification::assertNothingSent();
});

it('still invites the patient when staff do have an email for them', function () {
    Notification::fake();

    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311127,
        'first_name' => 'Sisa',
        'last_name' => 'Narcisa',
        'email' => 'sisa.narcisa@example.com',
    ])->assertCreated();

    Notification::assertSentTo(
        Student::query()->findOrFail(202311127),
        PatientAccountCreatedNotification::class,
    );
});

it('still rejects a duplicate number', function () {
    Student::query()->create([
        'student_number' => 202311128,
        'first_name' => 'Crisostomo',
        'last_name' => 'Ibarra',
        'password' => bcrypt('unused-staff-side-password'),
    ]);

    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311128,
        'first_name' => 'Crisostomo',
        'last_name' => 'Ibarra',
    ])->assertStatus(422)->assertJsonValidationErrors('student_number');
});

it('ignores a phone number if one is still sent', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311129,
        'first_name' => 'Maria',
        'last_name' => 'Clara',
        'phone' => 'not-a-phone',
    ])->assertCreated();

    expect(Student::query()->find(202311129))->not->toBeNull();
});

/**
 * The relaxation is for the counter only. The full registration page collects
 * contact details deliberately and must keep demanding them.
 */
it('does not relax the full registration form', function () {
    $this->actingAs(quickRegisterAs())->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202311130,
        'first_name' => 'Elias',
        'last_name' => 'Salome',
    ])->assertSessionHasErrors(['email'])
        ->assertSessionDoesntHaveErrors(['phone']);

    expect(Student::query()->find(202311130))->toBeNull();
});

/**
 * A student's affiliation is three levels deep — college > department >
 * program — and the triage card leads with the program. An employee has a
 * department (their workplace) and no program at all.
 */
it('stores a student across all three affiliation levels', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311131,
        'first_name' => 'Sabel',
        'last_name' => 'Basilio',
        'college_id' => collegeId('College of Engineering'),
        'department' => 'Civil Engineering',
        'program_id' => \App\Models\Program::where('name', 'BS Civil Engineering')->value('id'),
    ])->assertCreated()
        ->assertJsonPath('college', 'College of Engineering')
        ->assertJsonPath('department', 'Civil Engineering')
        ->assertJsonPath('program', 'BS Civil Engineering');

    $student = Student::query()->findOrFail(202311131);

    expect($student->program)->toBe('BS Civil Engineering')
        ->and($student->department)->toBe('Civil Engineering')
        ->and($student->college->name)->toBe('College of Engineering');
});

it('gives an employee a department but never a program', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 2023111251,
        'first_name' => 'Tandang',
        'last_name' => 'Sora',
        'department_id' => departmentId('Registrar’s Office'),
        'program_id' => \App\Models\Program::where('name', 'BS Civil Engineering')->value('id'),
    ])->assertCreated()
        ->assertJsonPath('department', 'Registrar’s Office')
        // Falls back to 'General' rather than echoing the program that was sent.
        ->assertJsonPath('program', 'General');

    expect(Employee::query()->findOrFail(2023111251)->department->name)->toBe('Registrar’s Office');
});

it('records a student who is both an athlete and a student assistant', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311132,
        'first_name' => 'Teodora',
        'last_name' => 'Alonso',
        'suffix' => 'III',
        'is_athlete' => true,
        'sport' => 'Volleyball',
        'is_student_assistant' => true,
        'student_assistant_department' => 'VPA OFFICE',
    ])->assertCreated();

    $student = Student::query()->findOrFail(202311132);

    expect($student->is_athlete)->toBeTrue()
        ->and($student->sport)->toBe('Volleyball')
        ->and($student->is_student_assistant)->toBeTrue()
        ->and($student->student_assistant_department)->toBe('VPA OFFICE')
        ->and($student->suffix)->toBe('III')
        // The suffix reads as part of the name rather than being stuck on the surname.
        ->and($student->name)->toBe('Teodora Alonso III');
});

it('requires the sport only while the athlete box is ticked', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311133,
        'first_name' => 'Gregoria',
        'last_name' => 'De Jesus',
        'is_athlete' => true,
    ])->assertStatus(422)->assertJsonValidationErrors('sport');

    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311133,
        'first_name' => 'Gregoria',
        'last_name' => 'De Jesus',
        'is_athlete' => false,
    ])->assertCreated();

    expect(Student::query()->findOrFail(202311133)->sport)->toBeNull();
});

/**
 * A sport typed in before the box was unticked must not be carried through —
 * the form dims the field, and the stored record should agree with it.
 */
it('drops a detail whose flag was left unticked', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311134,
        'first_name' => 'Melchora',
        'last_name' => 'Aquino',
        'is_athlete' => false,
        'sport' => 'Basketball',
        'is_student_assistant' => false,
        'student_assistant_department' => 'VPA OFFICE',
    ])->assertCreated();

    $student = Student::query()->findOrFail(202311134);

    expect($student->sport)->toBeNull()
        ->and($student->student_assistant_department)->toBeNull();
});

it('gives an employee a suffix and no role column at all', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 2023111252,
        'first_name' => 'Emilio',
        'last_name' => 'Jacinto',
        'suffix' => 'Jr',
        'department_id' => departmentId('Registrar’s Office'),
    ])->assertCreated();

    expect(Employee::query()->findOrFail(2023111252)->name)->toBe('Emilio Jacinto Jr')
        ->and(Schema::hasColumn('employees', 'role'))->toBeFalse();
});

/**
 * The registration form posts both number fields whichever patient type is
 * selected, so the unused one arrives as null. It must not be validated as a
 * number — the error would land on a field the rendered branch does not show,
 * making the register button look dead.
 */
it('ignores the number field belonging to the other patient type', function () {
    $this->actingAs(quickRegisterAs())->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => '202311135',
        'employee_number' => '',
        'first_name' => 'John',
        'last_name' => 'Lo',
        'middle_initial' => 'P',
        'birthdate' => '2000-01-15',
        'email' => 'john.lo@example.com',
        'college_id' => collegeId('College of Computing and Information Technology'),
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Student::query()->find(202311135))->not->toBeNull();

    $this->actingAs(quickRegisterAs())->post('/clinical/patients', [
        'patient_type' => 'employee',
        'student_number' => '',
        'employee_number' => '2023111253',
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'birthdate' => '1990-06-20',
        'email' => 'ana.reyes@example.com',
        'department_id' => departmentId('Registrar'),
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Employee::query()->find(2023111253))->not->toBeNull();
});

it('still demands the number that matches the chosen patient type', function () {
    $this->actingAs(quickRegisterAs())->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => '',
        'employee_number' => '',
        'first_name' => 'John',
        'last_name' => 'Lo',
        'email' => 'john.lo@example.com',
    ])->assertSessionHasErrors('student_number');
});

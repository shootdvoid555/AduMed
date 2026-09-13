<?php

use App\Models\Employee;
use App\Models\PatientMedicalInfo;
use App\Models\Student;
use App\Models\User;
use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Notification;

function quickRegisterAs(): User
{
    return User::factory()->create();
}

it('registers a walk-in student with nothing but a number and a name', function () {
    $staff = quickRegisterAs();

    $this->actingAs($staff)->postJson('/clinical/patients/quick', [
        'student_number' => 202311125,
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
    ])->assertCreated()
        ->assertJsonPath('id', 202311125)
        ->assertJsonPath('initial_password', 'dela cruz202311125');

    expect(Student::query()->find(202311125))->not->toBeNull()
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
        'password' => bcrypt('ibarra202311128'),
    ]);

    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311128,
        'first_name' => 'Crisostomo',
        'last_name' => 'Ibarra',
    ])->assertStatus(422)->assertJsonValidationErrors('student_number');
});

it('still rejects a malformed phone number', function () {
    $this->actingAs(quickRegisterAs())->postJson('/clinical/patients/quick', [
        'student_number' => 202311129,
        'first_name' => 'Maria',
        'last_name' => 'Clara',
        'phone' => 'not-a-phone',
    ])->assertStatus(422)->assertJsonValidationErrors('phone');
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
    ])->assertSessionHasErrors(['email', 'phone']);

    expect(Student::query()->find(202311130))->toBeNull();
});

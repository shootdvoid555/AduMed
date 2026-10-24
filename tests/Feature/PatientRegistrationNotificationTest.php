<?php

use App\Models\Student;
use App\Models\User;
use App\Notifications\PatientAccountCreatedNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

function registerPatientAs(): User
{
    return staffUser();
}

/**
 * The single most important assertion in this suite.
 *
 * The initial password is derived as strtolower(last_name) . student_number,
 * so anyone holding a student directory can guess it. It must never leave the
 * building over email or SMS — only face to face, read off the staff screen.
 */
it('never puts the initial password in the activation email', function () {
    $staff = registerPatientAs();

    $this->actingAs($staff)->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202600123,
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'birthdate' => '2000-01-01',
        'email' => 'maria.santos@example.com',
        'phone' => '09171234567',
    ])->assertRedirect();

    $student = Student::query()->findOrFail(202600123);
    $initialPassword = 'santos202600123';

    $rendered = (new PatientAccountCreatedNotification($student))
        ->toMail($student)
        ->render();

    expect((string) $rendered)->not->toContain($initialPassword)
        ->and((string) $rendered)->not->toContain('santos')
        ->and((string) $rendered)->toContain('Activate my account');
});

it('never puts the initial password or a signed link in the activation SMS', function () {
    $student = new Student([
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'email' => 'maria.santos@example.com',
        'phone' => '09171234567',
    ]);
    $student->student_number = 202600124;

    $sms = (new PatientAccountCreatedNotification($student))->toSms($student);

    expect($sms)->not->toContain('santos202600124')
        // A signed URL runs ~150 characters and would blow the segment budget.
        ->and($sms)->not->toContain('signature=')
        ->and($sms)->not->toContain('http')
        ->and(strlen($sms))->toBeLessThanOrEqual(155);
});

it('emails a new patient a signed activation link', function () {
    Notification::fake();

    $staff = registerPatientAs();

    $this->actingAs($staff)->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202600125,
        'first_name' => 'Jose',
        'last_name' => 'Rizal',
        'birthdate' => '2000-01-01',
        'email' => 'jose.rizal@example.com',
        'phone' => '09171234567',
    ])->assertRedirect();

    $student = Student::query()->findOrFail(202600125);

    Notification::assertSentTo($student, PatientAccountCreatedNotification::class);
});

it('rejects registration without an email or phone on file', function () {
    Notification::fake();

    $staff = registerPatientAs();

    $this->actingAs($staff)->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202600126,
        'first_name' => 'Andres',
        'last_name' => 'Bonifacio',
    ])->assertSessionHasErrors(['email', 'phone']);

    Notification::assertNothingSent();
});

/**
 * The initial password is derived from the surname and ID number, so printing
 * it on a shared clinic screen adds an exposure the rule alone does not. Staff
 * are told how to build it instead; the value itself is never sent to the page.
 */
it('never sends the initial password to the registration screen', function () {
    $staff = registerPatientAs();

    $response = $this->actingAs($staff)->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202600127,
        'first_name' => 'Gabriela',
        'last_name' => 'Silang',
        'birthdate' => '2000-01-01',
        'email' => 'gabriela.silang@example.com',
        'phone' => '09171234567',
    ]);

    $response->assertSessionHas('registeredPatient.patient_type', 'student')
        ->assertSessionMissing('registeredPatient.initial_password');

    expect(session('registeredPatient'))->not->toContain('silang202600127');
});

it('lets a patient activate their account through the signed link', function () {
    $student = Student::query()->create([
        'student_number' => 202600128,
        'first_name' => 'Apolinario',
        'last_name' => 'Mabini',
        'email' => 'apolinario.mabini@example.com',
        'password' => bcrypt('mabini202600128'),
        // As every registration path sets it; the column defaults to false,
        // which is how an already-activated account looks.
        'must_change_password' => true,
    ]);

    $url = URL::temporarySignedRoute(
        'patient.activate',
        now()->addDays(7),
        ['type' => 'student', 'id' => $student->student_number],
    );

    $this->get($url)->assertOk();

    $this->post($url, [
        'first_name' => 'Apolinario',
        'last_name' => 'Mabini',
        'birthdate' => '1864-07-23',
        'email' => 'apolinario.mabini@example.com',
        'password' => 'a-password-of-their-own',
        'password_confirmation' => 'a-password-of-their-own',
        'phone' => '0917 123 4567',
        'verified' => true,
    ])->assertRedirect(route('student.home'));

    $student->refresh();

    expect(Hash::check('a-password-of-their-own', $student->password))->toBeTrue()
        // Normalized on the way in by EncryptedPhoneCast.
        ->and($student->phone)->toBe('09171234567')
        ->and($this->isAuthenticated('student'))->toBeTrue();
});

it('rejects an activation link with a tampered signature', function () {
    Student::query()->create([
        'student_number' => 202600129,
        'first_name' => 'Melchora',
        'last_name' => 'Aquino',
        'password' => bcrypt('aquino202600129'),
    ]);

    $this->get('/patient/activate/student/202600129?expires=9999999999&signature=deadbeef')
        ->assertForbidden();
});

it('will not activate through the link until the details are verified', function () {
    $student = Student::query()->create([
        'student_number' => 202600130,
        'first_name' => 'Gregoria',
        'last_name' => 'de Jesus',
        'password' => bcrypt('dejesus202600130'),
        'must_change_password' => true,
    ]);

    $url = URL::temporarySignedRoute(
        'patient.activate',
        now()->addDays(7),
        ['type' => 'student', 'id' => $student->student_number],
    );

    $this->post($url, [
        'first_name' => 'Gregoria',
        'last_name' => 'de Jesus',
        'birthdate' => '1875-05-09',
        'password' => 'a-password-of-their-own',
        'password_confirmation' => 'a-password-of-their-own',
        'phone' => '09171234567',
    ])->assertSessionHasErrors(['email', 'verified']);

    expect($student->fresh()->must_change_password)->toBeTrue();
});

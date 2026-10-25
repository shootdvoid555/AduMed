<?php

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function accountStudent(int $number = 202601000): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Account',
        'last_name' => 'Student',
        'email' => "account{$number}@example.com",
        'phone' => '09171234567',
        'password' => Hash::make('password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
    ]);
}

function accountEmployee(int $number = 2026010001): Employee
{
    return Employee::query()->create([
        'employee_number' => $number,
        'first_name' => 'Account',
        'last_name' => 'Employee',
        'email' => "account{$number}@example.com",
        'phone' => '09171234568',
        'password' => Hash::make('password'),
        'birthdate' => '1990-01-01',
        'department_id' => departmentId('Registrar'),
    ]);
}

it('renders the account page with contact details and preferences', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->get('/student/account')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Patient/Account')
            ->where('contact.email', $student->email)
            ->where('preferences.sms_opt_out', false)
            ->where('preferences.email_opt_out', false)
            ->has('details'));
});

it('updates contact details and normalises the phone number', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => 'updated@example.com',
            'phone' => '+63 917 555 0000',
            'current_password' => 'password',
        ])
        ->assertRedirect(route('student.account.edit'));

    $student->refresh();

    expect($student->email)->toBe('updated@example.com')
        ->and($student->phone)->toBe('09175550000');
});

it('rejects an email already used by another patient', function () {
    $student = accountStudent();
    $other = accountStudent(202601002);

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => $other->email,
            'phone' => '09171234567',
            'current_password' => 'password',
        ])
        ->assertSessionHasErrors('email');
});

it('lets a patient keep their own email when changing only their phone', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => $student->email,
            'phone' => '09175550001',
        ])
        ->assertSessionHasNoErrors();

    expect($student->refresh()->phone)->toBe('09175550001');
});

it('rejects a phone number that is not a Philippine mobile', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => $student->email,
            'phone' => '12345',
        ])
        ->assertSessionHasErrors('phone');
});

it('changes the password through the code verification flow', function () {
    Notification::fake();

    $student = accountStudent();

    // Step 1: Send code
    $this->actingAs($student, 'student')
        ->post(route('student.account.password.code'))
        ->assertRedirect(route('student.account.edit'))
        ->assertSessionHas('status', 'A verification code has been sent to your email.');

    $code = null;
    Notification::assertSentTo($student, \App\Notifications\PatientPasswordResetCodeNotification::class, function ($notification) use (&$code) {
        $code = $notification->code;
        return true;
    });

    // Step 2: Verify code
    $this->actingAs($student, 'student')
        ->post(route('student.account.password.verify'), [
            'code' => $code,
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('patient_password_reset.logged_in_verified_at');

    // Step 3: Update password
    $this->actingAs($student, 'student')
        ->put(route('student.account.password'), [
            'password' => 'a-much-longer-password',
            'password_confirmation' => 'a-much-longer-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('student.account.edit'))
        ->assertSessionHas('status', 'Password updated.');

    expect(Hash::check('a-much-longer-password', $student->refresh()->password))->toBeTrue();
});

it('refuses password update without code verification', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->put(route('student.account.password'), [
            'password' => 'a-much-longer-password',
            'password_confirmation' => 'a-much-longer-password',
        ])
        ->assertSessionHasErrors('password');

    expect(Hash::check('password', $student->refresh()->password))->toBeTrue();
});

it('persists notification preferences', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account/preferences', [
            'sms_opt_out' => true,
            'email_opt_out' => true,
        ])
        ->assertRedirect(route('student.account.edit'));

    $student->refresh();

    expect($student->sms_opt_out)->toBeTrue()
        ->and($student->email_opt_out)->toBeTrue();
});

it('serves the account page to employees on their own routes', function () {
    $employee = accountEmployee();

    $this->actingAs($employee, 'employee')
        ->patch('/employee/account', [
            'email' => 'employee-updated@example.com',
            'phone' => '09175550002',
            'current_password' => 'password',
        ])
        ->assertRedirect(route('employee.account.edit'));

    expect($employee->refresh()->email)->toBe('employee-updated@example.com');
});

it('requires authentication', function () {
    $this->get('/student/account')->assertRedirect(route('patient.login'));
    $this->get('/employee/account')->assertRedirect(route('patient.login'));
});

<?php

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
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
            ->missing('contact.phone')
            ->where('preferences.email_opt_out', false)
            ->missing('preferences.sms_opt_out')
            ->has('details'));
});

it('updates contact details without a phone number', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => 'updated@example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('student.account.edit'));

    expect($student->refresh()->email)->toBe('updated@example.com');
});

it('rejects an email already used by another patient', function () {
    $student = accountStudent();
    $other = accountStudent(202601002);

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => $other->email,
            'current_password' => 'password',
        ])
        ->assertSessionHasErrors('email');
});

it('ignores a phone number if one is still submitted', function () {
    $student = accountStudent();

    $this->actingAs($student, 'student')
        ->patch('/student/account', [
            'email' => $student->email,
            'phone' => '09175550001',
        ])
        ->assertSessionHasNoErrors();

    expect(DB::table('students')->where('student_number', $student->student_number)->value('phone'))->toBeNull();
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
            'email_opt_out' => true,
            // Retired with SMS: accepted from an old form but never stored.
            'sms_opt_out' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('student.account.edit'));

    expect($student->refresh()->email_opt_out)->toBeTrue()
        ->and((bool) DB::table('students')->where('student_number', $student->student_number)->value('sms_opt_out'))->toBeFalse();
});

it('serves the account page to employees on their own routes', function () {
    $employee = accountEmployee();

    $this->actingAs($employee, 'employee')
        ->patch('/employee/account', [
            'email' => 'employee-updated@example.com',
            'current_password' => 'password',
        ])
        ->assertRedirect(route('employee.account.edit'));

    expect($employee->refresh()->email)->toBe('employee-updated@example.com');
});

it('requires authentication', function () {
    $this->get('/student/account')->assertRedirect(route('patient.login'));
    $this->get('/employee/account')->assertRedirect(route('patient.login'));
});

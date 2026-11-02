<?php

/**
 * Per-IP failed-login limit (OWASP assessment F-02), alongside each login
 * form's account|ip limit: patient 50 and staff 20 failures per 10 minutes
 * per client IP, in separate buckets, never cleared by a successful login.
 * Counters are preloaded with RateLimiter::hit() and time is frozen, so
 * nothing here depends on real elapsed time.
 */

use App\Models\Student;
use App\Support\Auth\LoginIpThrottle;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

const LIT_IP = '203.0.113.20';
const LIT_OTHER_IP = '203.0.113.21';

beforeEach(function () {
    $this->freezeTime();
});

function litPatientLogin($test, string $idNumber, string $password, string $ip = LIT_IP)
{
    return $test->withHeaders(['CF-Connecting-IP' => $ip])
        ->post('/patient/login', ['id_number' => $idNumber, 'password' => $password]);
}

function litStaffLogin($test, string $email, string $password, string $ip = LIT_IP)
{
    return $test->withHeaders(['CF-Connecting-IP' => $ip])
        ->post('/login', ['email' => $email, 'password' => $password]);
}

/** Preloads $count failures into a scope's IP bucket, as real failures would. */
function litPreloadIp(string $scope, int $count, string $ip = LIT_IP): void
{
    foreach (range(1, $count) as $_) {
        LoginIpThrottle::hit($scope, $ip);
    }
}

function litStudent(): Student
{
    return Student::query()->create([
        'student_number' => 202608001,
        'first_name' => 'Lit',
        'last_name' => 'Student',
        'password' => Hash::make('student-password'),
    ]);
}

it('locks patient login for an IP spraying different id numbers', function () {
    // 49 earlier failures, then the 50th as a real request on a new number.
    litPreloadIp(LoginIpThrottle::PATIENT, 49);
    litPatientLogin($this, '202600050', 'wrong-password')->assertSessionHasErrors(['id_number' => trans('auth.failed')]);

    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::PATIENT, LIT_IP)))->toBe(50);

    // Yet another new number, and a real account's correct password, are refused.
    litPatientLogin($this, '202600051', 'wrong-password')->assertSessionHasErrors('id_number');
    $student = litStudent();
    litPatientLogin($this, (string) $student->student_number, 'student-password');
    $this->assertGuest('student');
});

it('locks staff login for an IP spraying different emails', function () {
    litPreloadIp(LoginIpThrottle::STAFF, 19);
    litStaffLogin($this, 'spray-20@example.com', 'wrong-password')->assertSessionHasErrors(['email' => trans('auth.failed')]);

    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::STAFF, LIT_IP)))->toBe(20);

    $user = staffUser();
    litStaffLogin($this, $user->email, 'password')->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('keeps the existing per-account limit of 5 failures', function () {
    Event::fake([Lockout::class]);

    foreach (range(1, 5) as $_) {
        litStaffLogin($this, 'nobody@example.com', 'wrong-password')->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    litStaffLogin($this, 'nobody@example.com', 'wrong-password')
        ->assertSessionHasErrors(['email' => trans('auth.throttle', ['seconds' => 60, 'minutes' => 1])]);

    Event::assertDispatchedTimes(Lockout::class, 1);
    // Far below the IP limit, so a different account from the same IP still gets through.
    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::STAFF, LIT_IP)))->toBe(5);
    litStaffLogin($this, 'someone-else@example.com', 'wrong-password')->assertSessionHasErrors(['email' => trans('auth.failed')]);
});

it('does not lock out a different IP', function () {
    litPreloadIp(LoginIpThrottle::PATIENT, 50);
    litPreloadIp(LoginIpThrottle::STAFF, 20);

    $student = litStudent();
    litPatientLogin($this, (string) $student->student_number, 'student-password', LIT_OTHER_IP);
    $this->assertAuthenticated('student');

    $user = staffUser();
    litStaffLogin($this, $user->email, 'password', LIT_OTHER_IP);
    $this->assertAuthenticated('web');
});

it('lets a correct login through below the limit without clearing the IP counter', function () {
    litPreloadIp(LoginIpThrottle::PATIENT, 49);
    $student = litStudent();

    litPatientLogin($this, (string) $student->student_number, 'student-password');

    $this->assertAuthenticated('student');
    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::PATIENT, LIT_IP)))->toBe(49);
});

it('does not clear the staff IP counter on a successful staff login', function () {
    litPreloadIp(LoginIpThrottle::STAFF, 19);
    $user = staffUser();

    litStaffLogin($this, $user->email, 'password');

    $this->assertAuthenticated('web');
    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::STAFF, LIT_IP)))->toBe(19);
});

it('gives existing and nonexistent accounts the same lockout message', function () {
    $user = staffUser();
    $student = litStudent();
    litPreloadIp(LoginIpThrottle::STAFF, 20);
    litPreloadIp(LoginIpThrottle::PATIENT, 50);

    $expected = trans('auth.throttle', ['seconds' => 600, 'minutes' => 10]);

    // A real account with its correct password and an unknown one: identical.
    litStaffLogin($this, $user->email, 'password')->assertSessionHasErrors(['email' => $expected]);
    litStaffLogin($this, 'nobody@example.com', 'password')->assertSessionHasErrors(['email' => $expected]);
    litPatientLogin($this, (string) $student->student_number, 'student-password')->assertSessionHasErrors(['id_number' => $expected]);
    litPatientLogin($this, '202699999', 'student-password')->assertSessionHasErrors(['id_number' => $expected]);
});

it('keeps patient and staff IP counters independent', function () {
    litPreloadIp(LoginIpThrottle::PATIENT, 50);

    $user = staffUser();
    litStaffLogin($this, $user->email, 'password');
    $this->assertAuthenticated('web');

    expect(RateLimiter::attempts(LoginIpThrottle::key(LoginIpThrottle::STAFF, LIT_IP)))->toBe(0);
});

it('neither counts nor extends the window for a blocked request', function () {
    Event::fake([Lockout::class]);
    litPreloadIp(LoginIpThrottle::PATIENT, 50);
    $key = LoginIpThrottle::key(LoginIpThrottle::PATIENT, LIT_IP);

    $this->travel(4)->minutes();

    foreach (range(1, 3) as $i) {
        litPatientLogin($this, "20260010{$i}", 'wrong-password')
            ->assertSessionHasErrors(['id_number' => trans('auth.throttle', ['seconds' => 360, 'minutes' => 6])]);
    }

    // One Lockout per blocked request, no failures counted, window still ends 10 minutes after the first failure.
    Event::assertDispatchedTimes(Lockout::class, 3);
    expect(RateLimiter::attempts($key))->toBe(50)
        ->and(RateLimiter::availableIn($key))->toBe(360)
        ->and(RateLimiter::attempts('202600101|'.LIT_IP))->toBe(0);

    $this->travel(6)->minutes();
    expect(LoginIpThrottle::tooManyAttempts(LoginIpThrottle::PATIENT, LIT_IP))->toBeFalse();
});

it('reports the longer wait when the IP limit outlasts the account limit', function () {
    litPreloadIp(LoginIpThrottle::STAFF, 20);
    foreach (range(1, 5) as $_) {
        RateLimiter::hit('nobody@example.com|'.LIT_IP);
    }

    litStaffLogin($this, 'nobody@example.com', 'wrong-password')
        ->assertSessionHasErrors(['email' => trans('auth.throttle', ['seconds' => 600, 'minutes' => 10])]);
});

it('reports the longer wait when the account limit outlasts the IP limit', function () {
    litPreloadIp(LoginIpThrottle::STAFF, 20);
    $this->travel(570)->seconds();
    foreach (range(1, 5) as $_) {
        RateLimiter::hit('nobody@example.com|'.LIT_IP);
    }

    litStaffLogin($this, 'nobody@example.com', 'wrong-password')
        ->assertSessionHasErrors(['email' => trans('auth.throttle', ['seconds' => 60, 'minutes' => 1])]);
});

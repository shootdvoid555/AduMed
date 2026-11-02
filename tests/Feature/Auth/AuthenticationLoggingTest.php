<?php

/**
 * Authentication security logging (OWASP assessment F-03): structured log
 * lines with keyed pseudonyms for sign-in, failure, lockout and sign-out;
 * audit rows only for staff sign-in, explicit staff sign-out and self-service
 * password changes. Log lines are captured from MessageLogged, so the exact
 * message and context the app writes is what gets asserted.
 */

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\Audit;
use App\Support\Auth\AuthLogPseudonym;
use App\Support\Auth\LoginIpThrottle;
use Illuminate\Auth\Events\Logout;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

const ALT_IP = '203.0.113.40';

beforeEach(function () {
    $this->freezeTime();
    $this->authLogs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) {
        if (isset($log->context['event'])) {
            $this->authLogs[] = ['level' => $log->level, 'message' => $log->message, 'context' => $log->context];
        }
    });
});

/** @return list<array{level: string, message: string, context: array}> */
function altLogs($test, string $event): array
{
    return array_values(array_filter($test->authLogs, fn ($log) => $log['context']['event'] === $event));
}

function altStudent(): Student
{
    return Student::query()->create([
        'student_number' => 202609001,
        'first_name' => 'Alt',
        'last_name' => 'Student',
        'email' => 'alt-student@example.com',
        'password' => Hash::make('student-password'),
        'birthdate' => '2000-01-01',
        'college_id' => collegeId('College of Science'),
        'department' => 'IT',
    ]);
}

function altEmployee(): Employee
{
    return Employee::query()->create([
        'employee_number' => 2026090001,
        'first_name' => 'Alt',
        'last_name' => 'Employee',
        'email' => 'alt-employee@example.com',
        'password' => Hash::make('employee-password'),
        'birthdate' => '1990-01-01',
        'department_id' => departmentId('Registrar'),
    ]);
}

function altPost($test, string $uri, array $data)
{
    return $test->withHeaders(['CF-Connecting-IP' => ALT_IP])->post($uri, $data);
}

/** Every string the new logging wrote, for the "nothing sensitive" checks. */
function altEverything($test): string
{
    return json_encode([
        $test->authLogs,
        AuditLog::query()->where('action', 'like', 'auth.%')->get(['action', 'subject_type', 'subject_id', 'changes'])->toArray(),
    ]);
}

// --- Sign-in -------------------------------------------------------------------

it('records a staff sign-in in the audit log and the application log', function () {
    $user = staffUser();

    altPost($this, '/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertAuthenticated('web');

    $log = altLogs($this, 'login.succeeded');
    expect($log)->toHaveCount(1)
        ->and($log[0]['level'])->toBe('info')
        ->and($log[0]['context'])->toBe([
            'event' => 'login.succeeded',
            'guard' => 'web',
            'account' => AuthLogPseudonym::account('web', $user->email),
            'ip' => AuthLogPseudonym::ip(ALT_IP),
        ]);

    $row = AuditLog::where('action', AuditLog::AUTH_LOGIN)->sole();
    expect($row->user_id)->toBe($user->id)
        ->and($row->role)->toBe($user->clinicStaff->role)
        ->and($row->subject_id)->toBeNull()
        ->and($row->changes)->toBe(['guard' => 'web']);
});

it('logs a patient sign-in without an audit row', function () {
    $student = altStudent();

    altPost($this, '/patient/login', ['id_number' => '202609001', 'password' => 'student-password']);
    $this->assertAuthenticated('student');

    $log = altLogs($this, 'login.succeeded');
    expect($log)->toHaveCount(1)
        ->and($log[0]['context']['guard'])->toBe('student')
        ->and($log[0]['context']['account'])->toBe(AuthLogPseudonym::account('student', '202609001'))
        ->and(AuditLog::where('action', AuditLog::AUTH_LOGIN)->exists())->toBeFalse();
});

// --- Failures --------------------------------------------------------------------

it('logs a failed sign-in with pseudonyms only and no audit row', function () {
    $user = staffUser();

    altPost($this, '/login', ['email' => '  '.strtoupper($user->email).' ', 'password' => 'Wrong-Secret-123']);

    $log = altLogs($this, 'login.failed');
    expect($log)->toHaveCount(1)
        // Same pseudonym as a sign-in with the normalized address.
        ->and($log[0]['context'])->toBe([
            'event' => 'login.failed',
            'guard' => 'web',
            'account' => AuthLogPseudonym::account('web', $user->email),
            'ip' => AuthLogPseudonym::ip(ALT_IP),
        ])
        ->and(AuditLog::where('action', 'like', 'auth.%')->exists())->toBeFalse();

    $all = altEverything($this);
    expect($all)->not->toContain('Wrong-Secret-123')
        ->and($all)->not->toContain(strtolower($user->email))
        ->and($all)->not->toContain(ALT_IP)
        ->and($all)->not->toContain('email_hash');
});

it('logs the same shape for a real and an unknown account', function () {
    altStudent();

    altPost($this, '/patient/login', ['id_number' => '202609001', 'password' => 'wrong-password']);
    altPost($this, '/patient/login', ['id_number' => '202609999', 'password' => 'wrong-password']);

    [$real, $unknown] = altLogs($this, 'login.failed');
    expect(array_keys($real['context']))->toBe(array_keys($unknown['context']))
        ->and($real['message'])->toBe($unknown['message'])
        ->and($real['level'])->toBe($unknown['level'])
        ->and($unknown['context']['account'])->toBe(AuthLogPseudonym::account('student', '202609999'))
        ->and(json_encode($this->authLogs))->not->toContain('202609001')
        ->and(json_encode($this->authLogs))->not->toContain('202609999');
});

// --- Lockouts --------------------------------------------------------------------

it('warns once per window for an account lockout', function () {
    foreach (range(1, 5) as $_) {
        altPost($this, '/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }
    foreach (range(1, 3) as $_) {
        altPost($this, '/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }

    $warnings = altLogs($this, 'login.locked_out');
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['level'])->toBe('warning')
        ->and($warnings[0]['context'])->toBe([
            'event' => 'login.locked_out',
            'guard' => 'web',
            'limit' => 'account',
            'account' => AuthLogPseudonym::account('web', 'nobody@example.com'),
            'retry_after_s' => 60,
        ]);

    // A new window, after the first lock expired, warns again.
    $this->travel(61)->seconds();
    foreach (range(1, 6) as $_) {
        altPost($this, '/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }
    expect(altLogs($this, 'login.locked_out'))->toHaveCount(2);
});

it('warns once per window for an IP lockout, independently of account lockouts', function () {
    foreach (range(1, 50) as $_) {
        LoginIpThrottle::hit(LoginIpThrottle::PATIENT, ALT_IP);
    }

    $this->travel(2)->minutes();
    foreach (range(1, 4) as $i) {
        altPost($this, '/patient/login', ['id_number' => "20260900{$i}", 'password' => 'wrong']);
    }

    $warnings = altLogs($this, 'login.locked_out');
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['context'])->toBe([
            'event' => 'login.locked_out',
            'guard' => 'student',
            'limit' => 'ip',
            'ip' => AuthLogPseudonym::ip(ALT_IP),
            'retry_after_s' => 480,
        ]);

    // The dedupe key expires with the limit, not later: repeated blocked
    // requests did not extend it.
    $this->travel(481)->seconds();
    expect(cache()->has('auth-lockout-logged:ip:patient:'.AuthLogPseudonym::ip(ALT_IP)))->toBeFalse();
});

it('writes one warning per limit when both are active', function () {
    foreach (range(1, 20) as $_) {
        LoginIpThrottle::hit(LoginIpThrottle::STAFF, ALT_IP);
    }
    foreach (range(1, 5) as $_) {
        RateLimiter::hit('nobody@example.com|'.ALT_IP);
    }

    foreach (range(1, 3) as $_) {
        altPost($this, '/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
    }

    $limits = array_map(fn ($log) => $log['context']['limit'], altLogs($this, 'login.locked_out'));
    sort($limits);
    expect($limits)->toBe(['account', 'ip']);
});

// --- Sign-out --------------------------------------------------------------------

it('records an explicit staff sign-out in both logs', function () {
    $user = staffUser();
    $this->actingAs($user);

    $this->withHeaders(['CF-Connecting-IP' => ALT_IP])->post('/logout');

    $log = altLogs($this, 'logout');
    expect($log)->toHaveCount(1)
        ->and($log[0]['context'])->toBe([
            'event' => 'logout',
            'guard' => 'web',
            'account' => AuthLogPseudonym::account('web', $user->email),
            'ip' => AuthLogPseudonym::ip(ALT_IP),
            'reason' => 'explicit',
        ]);

    $row = AuditLog::where('action', AuditLog::AUTH_LOGOUT)->sole();
    expect($row->user_id)->toBe($user->id)->and($row->role)->toBe($user->clinicStaff->role);
});

it('logs a patient sign-out without an audit row', function () {
    $student = altStudent();
    $this->actingAs($student, 'student');

    $this->post('/patient/logout');

    $log = altLogs($this, 'logout');
    expect($log)->toHaveCount(1)
        ->and($log[0]['context']['guard'])->toBe('student')
        ->and($log[0]['context']['reason'])->toBe('explicit')
        ->and(AuditLog::where('action', AuditLog::AUTH_LOGOUT)->exists())->toBeFalse();
});

it('classifies a deactivated account being signed out as forced', function () {
    $user = staffUser();
    $user->clinicStaff->update(['is_active' => false]);
    $this->actingAs($user);

    $this->get('/profile');

    $log = altLogs($this, 'logout');
    expect($log)->toHaveCount(1)
        ->and($log[0]['context']['reason'])->toBe('forced')
        ->and(AuditLog::where('action', AuditLog::AUTH_LOGOUT)->exists())->toBeFalse();
});

it('classifies a staff session ended by a patient sign-in as replaced', function () {
    $user = staffUser();
    altStudent();
    $this->actingAs($user);

    altPost($this, '/patient/login', ['id_number' => '202609001', 'password' => 'student-password']);

    $log = altLogs($this, 'logout');
    expect($log)->toHaveCount(1)
        ->and($log[0]['context']['guard'])->toBe('web')
        ->and($log[0]['context']['reason'])->toBe('replaced')
        ->and(AuditLog::where('action', AuditLog::AUTH_LOGOUT)->exists())->toBeFalse();
});

it('ignores a sign-out with nobody signed in', function () {
    // A patient sign-in clears the (empty) staff guard first.
    altStudent();
    altPost($this, '/patient/login', ['id_number' => '202609001', 'password' => 'student-password']);

    event(new Logout('web', null));

    expect(altLogs($this, 'logout'))->toBeEmpty();
});

// --- Password changes ----------------------------------------------------------

it('audits a staff password change', function () {
    $user = staffUser();

    $this->actingAs($user)->put('/password', [
        'current_password' => 'password',
        'password' => 'A-New-Staff-Passphrase-1',
        'password_confirmation' => 'A-New-Staff-Passphrase-1',
    ])->assertSessionHasNoErrors();

    $row = AuditLog::where('action', AuditLog::AUTH_PASSWORD_CHANGED)->sole();
    expect($row->user_id)->toBe($user->id)
        ->and($row->changes)->toBe(['by' => 'self', 'flow' => 'staff_account'])
        ->and(altEverything($this))->not->toContain('A-New-Staff-Passphrase-1');
});

it('audits a patient in-account password change with a pseudonym only', function () {
    $employee = altEmployee();

    $this->actingAs($employee, 'employee')
        ->withSession(['patient_password_reset.logged_in_verified_at' => now()])
        ->put(route('employee.account.password'), [
            'password' => 'A-New-Patient-Passphrase-1',
            'password_confirmation' => 'A-New-Patient-Passphrase-1',
        ])->assertSessionHasNoErrors();

    $row = AuditLog::where('action', AuditLog::AUTH_PASSWORD_CHANGED)->sole();
    expect($row->subject_id)->toBeNull()
        ->and($row->user_id)->toBeNull()
        ->and($row->changes)->toBe([
            'by' => 'self',
            'flow' => 'patient_account',
            'patient_type' => 'employee',
            'account' => AuthLogPseudonym::account('employee', '2026090001'),
        ]);

    $all = altEverything($this);
    expect($all)->not->toContain('2026090001')
        ->and($all)->not->toContain('alt-employee@example.com')
        ->and($all)->not->toContain('A-New-Patient-Passphrase-1');
});

it('audits a completed patient forgot-password reset with a pseudonym only', function () {
    altStudent();

    $this->withSession([
        'patient_password_reset.verified_type' => 'student',
        'patient_password_reset.verified_number' => 202609001,
        'patient_password_reset.verified_at' => now(),
    ])->post(route('patient.password.reset.store'), [
        'password' => 'A-New-Patient-Passphrase-2',
        'password_confirmation' => 'A-New-Patient-Passphrase-2',
    ])->assertRedirect(route('patient.login'));

    $row = AuditLog::where('action', AuditLog::AUTH_PASSWORD_CHANGED)->sole();
    expect($row->subject_id)->toBeNull()
        ->and($row->changes)->toBe([
            'by' => 'self',
            'flow' => 'patient_forgot',
            'patient_type' => 'student',
            'account' => AuthLogPseudonym::account('student', '202609001'),
        ])
        ->and(altEverything($this))->not->toContain('202609001');
});

it('writes no audit row when the password change is rejected', function () {
    $user = staffUser();

    $this->actingAs($user)->put('/password', [
        'current_password' => 'not-the-password',
        'password' => 'A-New-Staff-Passphrase-1',
        'password_confirmation' => 'A-New-Staff-Passphrase-1',
    ])->assertSessionHasErrors();

    expect(AuditLog::where('action', AuditLog::AUTH_PASSWORD_CHANGED)->exists())->toBeFalse();
});

// --- Audit actor -----------------------------------------------------------------

it('attributes an audit row to an explicit actor over the signed-in user', function () {
    $signedIn = staffUser();
    $actor = staffUser(\App\Support\Rbac\Role::NURSE);
    $this->actingAs($signedIn);

    Audit::record(AuditLog::AUTH_LOGIN, null, [], null, $actor);

    $row = AuditLog::where('action', AuditLog::AUTH_LOGIN)->sole();
    expect($row->user_id)->toBe($actor->id)->and($row->role)->toBe(\App\Support\Rbac\Role::NURSE);
});

it('still attributes existing callers to the signed-in user', function () {
    $signedIn = staffUser();
    $this->actingAs($signedIn);

    Audit::record(AuditLog::SETTINGS_CHANGED, null, ['x' => [1, 2]]);

    expect(AuditLog::where('action', AuditLog::SETTINGS_CHANGED)->sole()->user_id)->toBe($signedIn->id);
});

// --- Pseudonyms ------------------------------------------------------------------

it('derives consistent, domain-separated pseudonyms', function () {
    expect(AuthLogPseudonym::account('web', ' Staff@Example.com '))->toBe(AuthLogPseudonym::account('web', 'staff@example.com'))
        ->and(AuthLogPseudonym::account('web', 'x'))->toHaveLength(32)->toMatch('/^[0-9a-f]{32}$/')
        ->and(AuthLogPseudonym::account('student', '1.2.3.4'))->not->toBe(AuthLogPseudonym::ip('1.2.3.4'))
        ->and(AuthLogPseudonym::account('student', '202609001'))->not->toBe(AuthLogPseudonym::account('employee', '202609001'));
});

it('keys pseudonyms with the decoded base64 application key', function () {
    $raw = random_bytes(32);
    config(['app.key' => 'base64:'.base64_encode($raw)]);

    expect(AuthLogPseudonym::ip('203.0.113.1'))
        ->toBe(substr(hash_hmac('sha256', 'auth-ip|203.0.113.1', $raw), 0, 32));

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    expect(AuthLogPseudonym::ip('203.0.113.1'))->not->toBe(substr(hash_hmac('sha256', 'auth-ip|203.0.113.1', $raw), 0, 32));
});

// --- Failure tolerance -----------------------------------------------------------

it('still signs staff in when the audit write fails', function () {
    Exceptions::fake();
    AuditLog::creating(fn () => throw new RuntimeException('audit store down'));
    $user = staffUser();

    altPost($this, '/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticated('web');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'audit store down');
});

it('still signs in when the logging itself throws', function () {
    Exceptions::fake();
    Event::listen(MessageLogged::class, function (MessageLogged $log) {
        if (($log->context['event'] ?? null) === 'login.succeeded') {
            throw new RuntimeException('log sink down');
        }
    });
    altStudent();

    altPost($this, '/patient/login', ['id_number' => '202609001', 'password' => 'student-password']);

    $this->assertAuthenticated('student');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'log sink down');
});

it('still changes the password when the audit write fails', function () {
    Exceptions::fake();
    AuditLog::creating(fn () => throw new RuntimeException('audit store down'));
    $user = staffUser();

    $this->actingAs($user)->put('/password', [
        'current_password' => 'password',
        'password' => 'A-New-Staff-Passphrase-1',
        'password_confirmation' => 'A-New-Staff-Passphrase-1',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('A-New-Staff-Passphrase-1', $user->refresh()->password))->toBeTrue();
});

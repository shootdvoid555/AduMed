<?php

use App\Models\Student;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentStatusChangedNotification;
use App\Notifications\OutbreakAlertNotification;
use App\Notifications\PatientAccountCreatedNotification;
use App\Notifications\PatientPasswordResetCodeNotification;
use App\Notifications\RescheduleOfferExpiredNotification;
use App\Support\Rbac\Role;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Resend\Exceptions\ErrorException as ResendError;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
 * Activation and password-reset emails are sent during the request — a
 * direct call to the mail transport (Resend's REST API in production) — not
 * queued, so neither a queue worker nor the GitHub-triggered scheduler is
 * involved. The SMS half of the activation invite stays queued.
 *
 * Isolation: in-memory SQLite (phpunit.xml) with the database queue, so a
 * queued job shows up as a row; the `array` mailer (nothing leaves the
 * process) or a failing stand-in transport. Auto-drain is off: no worker
 * runs, so anything delivered was delivered synchronously.
 */

beforeEach(function () {
    config(['queue.default' => 'database', 'queue.auto_drain' => false]);
});

function accountEmailPatient(int $number = 202606001, array $attributes = []): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Account',
        'last_name' => 'Email',
        'email' => "account{$number}@example.test",
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
        ...$attributes,
    ]);
}

/** @return Collection<int, SentMessage> */
function sentMail()
{
    return app('mailer')->getSymfonyTransport()->messages();
}

/** Channels of every queued notification job, in queue order. */
function queuedChannels(): array
{
    return DB::table('jobs')->pluck('payload')
        ->map(fn ($payload) => unserialize(json_decode($payload, true)['data']['command'])->channels)
        ->all();
}

/** Make every send fail the way a Resend API error does. */
function failMailWith(Throwable $error): void
{
    Mail::extend('failing', fn () => new class($error) extends AbstractTransport
    {
        public function __construct(private Throwable $error)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            throw $this->error;
        }

        public function __toString(): string
        {
            return 'failing';
        }
    });

    config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing']);
    app('mail.manager')->forgetMailers();
}

/** A provider error whose message, like Resend's, echoes sensitive request data. */
function leakyProviderError(): TransportException
{
    return new TransportException(
        'Request to the Resend API failed. Reason: invalid recipient account202606001@example.test https://example.test/patient/activate/student/1?signature=SECRET-SIG code 123456',
        previous: new ResendError(['message' => 'invalid recipient', 'name' => 'validation_error', 'statusCode' => 422]),
    );
}

// --- Account activation ------------------------------------------------------

it('sends the staff-issued activation email during the request, with its signed link', function () {
    $patient = accountEmailPatient();

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('patient.management.activation-link', ['type' => 'student', 'id' => $patient->getKey()]))
        ->assertSessionHas('status', 'activation-link-sent');

    $message = sentMail()->sole()->getOriginalMessage();

    expect($message->getTo()[0]->getAddress())->toBe('account202606001@example.test')
        ->and($message->getSubject())->toBe('Activate your Adamson University clinic account')
        ->and($message->getHtmlBody())->toMatch('#/patient/activate/student/202606001\?expires=\d+&amp;signature=[0-9a-f]{64}#')
        // No phone on file: nothing queued at all.
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($patient->fresh()->must_change_password)->toBeTrue();
});

it('queues only the SMS, never a second email, when the patient has a phone', function () {
    $patient = accountEmailPatient(202606002, ['phone' => '09171234567']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('patient.management.activation-link', ['type' => 'student', 'id' => $patient->getKey()]))
        ->assertSessionHas('status', 'activation-link-sent');

    expect(sentMail())->toHaveCount(1)
        ->and(queuedChannels())->toBe([['sms']]);
});

it('sends the activation email during registration and reports it to the registering screen', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202606003,
        'first_name' => 'Reg',
        'last_name' => 'Istered',
        'birthdate' => '2000-01-01',
        'email' => 'reg.istered@example.test',
        'phone' => '09171234567',
    ])->assertSessionHas('registeredPatient.activation_email', 'sent');

    expect(sentMail()->sole()->getOriginalMessage()->getTo()[0]->getAddress())->toBe('reg.istered@example.test')
        ->and(queuedChannels())->toBe([['sms']]);
});

it('registers a walk-in with no email straight away, sending nothing', function () {
    $this->actingAs(staffUser(Role::DIRECTOR))->postJson('/clinical/patients/quick', [
        'patient_type' => 'student',
        'student_number' => 202606004,
        'first_name' => 'Walk',
        'last_name' => 'In',
    ])->assertCreated()->assertJson(['activation_email' => 'no-email']);

    expect(sentMail())->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('keeps CSV-imported invites queued rather than sending one per row during the import', function () {
    $csv = "student_number,first_name,last_name,email,phone\n202606005,Csv,Row,csv.row@example.test,09171234567\n";

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('clinical.patients.import.students'), ['file' => UploadedFile::fake()->createWithContent('students.csv', $csv)])
        ->assertRedirect();

    expect(sentMail())->toHaveCount(0)
        // One queued job per channel — mail and SMS — exactly as before.
        ->and(queuedChannels())->toBe([['mail'], ['sms']]);
});

it('reports a failed activation email to staff, logs it without secrets, and sends no SMS', function () {
    Log::spy();
    failMailWith(leakyProviderError());
    $patient = accountEmailPatient(202606006, ['phone' => '09171234567']);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('patient.management.activation-link', ['type' => 'student', 'id' => $patient->getKey()]))
        ->assertSessionHasErrors(['activation' => "The activation email couldn't be sent right now. Please try again in a few minutes."]);

    expect($patient->fresh()->must_change_password)->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(0);

    Log::shouldHaveReceived('error')->once()->withArgs(function ($message, $context) {
        $logged = json_encode($context);

        return $message === 'Email could not be sent.'
            && $context === [
                'purpose' => 'account-activation',
                'patient_type' => 'student',
                'patient_id' => 202606006,
                'error' => 'TransportException < ErrorException',
                'provider_status' => 422,
            ]
            && ! str_contains($logged, '@') && ! str_contains($logged, 'signature') && ! str_contains($logged, '123456');
    });
    Log::shouldNotHaveReceived('info', fn ($message) => $message === 'Patient activation link issued.');
});

it('still registers the patient when the activation email fails, and says so', function () {
    failMailWith(new TransportException('Connection timed out'));

    $this->actingAs(staffUser(Role::DIRECTOR))->post('/clinical/patients', [
        'patient_type' => 'student',
        'student_number' => 202606007,
        'first_name' => 'Still',
        'last_name' => 'Registered',
        'birthdate' => '2000-01-01',
        'email' => 'still.registered@example.test',
        'phone' => '09171234567',
    ])->assertSessionHas('registeredPatient.activation_email', 'failed');

    expect(Student::find(202606007))->not->toBeNull()
        // No "check your email" SMS for an email that didn't go out.
        ->and(DB::table('jobs')->count())->toBe(0);
});

// --- Password-reset code -----------------------------------------------------

function activatedPatient(int $number = 202606010): Student
{
    return accountEmailPatient($number, ['must_change_password' => false]);
}

it('sends the password-reset code during the request', function () {
    $patient = activatedPatient();

    $this->post(route('patient.password.email'), ['email' => $patient->email])
        ->assertRedirect(route('patient.password.verify'));

    $message = sentMail()->sole()->getOriginalMessage();

    expect($message->getTo()[0]->getAddress())->toBe($patient->email)
        ->and($message->getHtmlBody())->toMatch('/\b\d{6}\b/')
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('patient_password_reset_codes')->whereNull('used_at')->count())->toBe(1);
});

it('answers a failed reset-code email exactly like an unknown address, and lets the patient retry at once', function () {
    $patient = activatedPatient(202606011);
    Log::spy();
    failMailWith(leakyProviderError());

    $failed = $this->post(route('patient.password.email'), ['email' => $patient->email]);
    $unknown = $this->post(route('patient.password.email'), ['email' => 'nobody@example.test']);

    expect($failed->getStatusCode())->toBe($unknown->getStatusCode())
        ->and($failed->headers->get('Location'))->toBe($unknown->headers->get('Location'))
        ->and(session('status'))->toBe("If that email is on file, we've sent a verification code.")
        // The undelivered code is retired, so it neither works nor holds the cooldown.
        ->and(DB::table('patient_password_reset_codes')->whereNull('used_at')->count())->toBe(0);

    Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $message === 'Email could not be sent.'
        && $context['purpose'] === 'password-reset-code'
        && ! str_contains(json_encode($context), '@'));

    // Provider back: an immediate retry is not refused by the cooldown.
    config(['mail.default' => 'array']);
    app('mail.manager')->forgetMailers();
    $this->post(route('patient.password.email'), ['email' => $patient->email]);

    expect(sentMail())->toHaveCount(1);
});

it('tells a signed-in patient when the code could not be sent', function () {
    $patient = activatedPatient(202606012);
    $patient->update(['birthdate' => '2000-01-01']);
    failMailWith(new TransportException('Connection timed out'));

    $this->actingAs($patient, 'student')
        ->post(route('student.account.password.code'))
        ->assertSessionHas('status', "We couldn't send a verification code right now. Please try again in a few minutes.");
});

// --- Unchanged behaviour ------------------------------------------------------

it('leaves other notifications queued', function (string $class) {
    expect(is_subclass_of($class, ShouldQueue::class))->toBeTrue();
})->with([
    AppointmentStatusChangedNotification::class,
    AppointmentReminderNotification::class,
    RescheduleOfferExpiredNotification::class,
    OutbreakAlertNotification::class,
    PatientAccountCreatedNotification::class, // still queued for its SMS and the CSV import
]);

it('keeps the reset-code notification mail-only', function () {
    expect((new PatientPasswordResetCodeNotification('123456'))->via(new Student))->toBe(['mail']);
});

it('builds the Resend transport with request timeouts', function () {
    $transport = app('mail.manager')->createSymfonyTransport(['transport' => 'resend', 'key' => 're_test_not_a_real_key']);

    $read = fn (object $object, string $property) => (new ReflectionProperty($object, $property))->getValue($object);
    $guzzle = $read($read($read($transport, 'resend'), 'transporter'), 'client');

    expect($transport)->toBeInstanceOf(ResendTransport::class)
        ->and($guzzle->getConfig('timeout'))->toBe(10)
        ->and($guzzle->getConfig('connect_timeout'))->toBe(5);
});

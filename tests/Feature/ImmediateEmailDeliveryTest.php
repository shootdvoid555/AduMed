<?php

use App\Console\Commands\DrainQueueCommand;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use App\Support\QueueDrain\QueueDrainLauncher;
use App\Support\QueueDrain\QueueWorkerProcess;
use App\Support\Rbac\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/*
 * The activation email goes out as soon as it is requested, with no
 * GitHub-triggered scheduled run involved: queueing it launches a drain at
 * the end of the request, the worker sends it, and a transient provider
 * failure is retried within the same drain.
 *
 * Isolation: in-memory SQLite (phpunit.xml); the database cache store, as in
 * production; the `array` mailer, so nothing is sent.
 */

beforeEach(function () {
    config([
        'cache.default' => 'database',
        'queue.default' => 'database',
        'queue.auto_drain' => true,
    ]);

    // Never start a real process from a test.
    recordingLauncher();
});

function deliveryPatient(int $number = 202605001): Student
{
    return Student::query()->create([
        'student_number' => $number,
        'first_name' => 'Delivery',
        'last_name' => 'Patient',
        'email' => "delivery{$number}@example.test",
        'password' => Hash::make('unknown-random-secret'),
        'must_change_password' => true,
    ]);
}

/** Records launches and whether the queued job was visible at that moment. */
function recordingLauncher(): QueueDrainLauncher
{
    $launcher = new class extends QueueDrainLauncher
    {
        /** @var list<int> pending jobs seen by each launch */
        public array $jobsVisibleAtLaunch = [];

        protected function spawn(array $command): bool
        {
            $this->jobsVisibleAtLaunch[] = DB::table('jobs')->count();

            return true;
        }
    };

    app()->instance(QueueDrainLauncher::class, $launcher);

    return $launcher;
}

it('sends a staff-sent activation email during the request and queues nothing, so no drain is launched', function () {
    $launcher = recordingLauncher();
    $patient = deliveryPatient(202605010);

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('patient.management.activation-link', ['type' => 'student', 'id' => $patient->getKey()]))
        ->assertSessionHas('status', 'activation-link-sent');

    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($launcher->jobsVisibleAtLaunch)->toBe([]);
});

it('launches a drain once a queued activation email is in the queue', function () {
    $launcher = recordingLauncher();
    $csv = "student_number,first_name,last_name,email\n202605011,Csv,Row,csv.row@example.test\n";

    $this->actingAs(staffUser(Role::DIRECTOR))
        ->post(route('clinical.patients.import.students'), ['file' => UploadedFile::fake()->createWithContent('students.csv', $csv)])
        ->assertRedirect();

    // CSV invites stay queued; queueing one started a drain, and only once
    // the job row was visible to it.
    $queued = DB::table('jobs')->get()->map(fn ($job) => json_decode($job->payload, true)['displayName']);

    expect($queued->all())->toBe([PatientAccountCreatedNotification::class])
        ->and($launcher->jobsVisibleAtLaunch)->toBe([1]);
});

it('sends the queued activation email and removes it from the queue', function () {
    $patient = deliveryPatient(202605002);
    $patient->notify(new PatientAccountCreatedNotification($patient));
    expect(DB::table('jobs')->count())->toBe(1);

    // The same worker command the drain runs, in-process.
    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 3]);

    $sent = app('mailer')->getSymfonyTransport()->messages();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($sent)->toHaveCount(1)
        ->and($sent->first()->getOriginalMessage()->getSubject())->toBe('Activate your Adamson University clinic account');
});

/** A worker standing in for queue:work; $during gets the run number. */
function retryWorker(Closure $during): QueueWorkerProcess
{
    $worker = new class($during) extends QueueWorkerProcess
    {
        public int $runs = 0;

        public function __construct(private Closure $during) {}

        public function run(): int
        {
            ($this->during)(++$this->runs);

            return 0;
        }
    };

    app()->instance(QueueWorkerProcess::class, $worker);

    return $worker;
}

/** The queue row of a job the worker just failed, back in after $backoff. */
function failAndRelease(int $backoff): void
{
    DB::table('jobs')->updateOrInsert(['id' => 1], [
        'queue' => 'default', 'payload' => '{}', 'attempts' => DB::table('jobs')->where('id', 1)->value('attempts') + 1,
        'reserved_at' => null, 'available_at' => now()->getTimestamp() + $backoff, 'created_at' => now()->getTimestamp(),
    ]);
}

it('retries a transient mail failure within the same drain, on the notification\'s backoff', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);

    // Attempt 1 fails (back in 30s), attempt 2 fails (back in 120s),
    // attempt 3 succeeds.
    $worker = retryWorker(fn (int $run) => match ($run) {
        1 => failAndRelease(30),
        2 => failAndRelease(120),
        3 => DB::table('jobs')->delete(),
    });

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(3)
        ->and(DB::table('jobs')->count())->toBe(0);
    Sleep::assertSequence([Sleep::for(31)->seconds(), Sleep::for(121)->seconds()]);
});

it('bounds retry waiting, leaving a still-failing job for a later trigger', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    Log::spy();

    $worker = retryWorker(fn () => failAndRelease(30));

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(1 + DrainQueueCommand::MAX_RETRY_WAITS)
        ->and(DB::table('jobs')->count())->toBe(1);
    Sleep::assertSleptTimes(DrainQueueCommand::MAX_RETRY_WAITS);
});

it('does not wait for a job delayed beyond the retry window', function () {
    $this->freezeTime();
    Sleep::fake();

    $worker = retryWorker(fn () => failAndRelease(DrainQueueCommand::RETRY_WAIT_SECONDS + 60));

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(1);
    Sleep::assertNeverSlept();
});

it('keeps every activation-email retry inside one drain\'s retry window', function () {
    $notification = new PatientAccountCreatedNotification(new Student);
    $retryDelays = array_slice($notification->backoff, 0, $notification->tries - 1);

    expect(count($retryDelays))->toBeLessThanOrEqual(DrainQueueCommand::MAX_RETRY_WAITS)
        ->and(max($retryDelays))->toBeLessThanOrEqual(DrainQueueCommand::RETRY_WAIT_SECONDS);
});

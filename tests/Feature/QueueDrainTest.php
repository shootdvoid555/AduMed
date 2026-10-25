<?php

use App\Console\Commands\DrainQueueCommand;
use App\Support\QueueDrain\QueueDrainLauncher;
use App\Support\QueueDrain\QueueWorkerProcess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/*
 * The free-tier queue drain: QueueDrainLauncher starts a detached, bounded
 * `queue:drain` (DrainQueueCommand), at most one runs at a time, and the
 * scheduled-run endpoint never works the queue inside its request.
 *
 * Cache coordination is tested on the database store — the one production
 * uses — since the array store would not show whether it holds across
 * processes.
 */

beforeEach(function () {
    config(['cache.default' => 'database']);
});

/** A launcher that records what it would start instead of starting it. */
function fakeLauncher(bool|Throwable $spawnResult = true): QueueDrainLauncher
{
    $launcher = new class($spawnResult) extends QueueDrainLauncher
    {
        /** @var list<list<string>> */
        public array $spawned = [];

        public function __construct(private bool|Throwable $result) {}

        protected function spawn(array $command): bool
        {
            $this->spawned[] = $command;

            if ($this->result instanceof Throwable) {
                throw $this->result;
            }

            return $this->result;
        }
    };

    app()->instance(QueueDrainLauncher::class, $launcher);

    return $launcher;
}

/** A worker that records runs, optionally holding or failing. */
function fakeWorker(?Closure $during = null): QueueWorkerProcess
{
    $worker = new class($during) extends QueueWorkerProcess
    {
        public int $runs = 0;

        public function __construct(private ?Closure $during) {}

        public function run(): int
        {
            $this->runs++;

            return $this->during ? ($this->during)($this->runs) : 0;
        }
    };

    app()->instance(QueueWorkerProcess::class, $worker);

    return $worker;
}

function queueAvailableJob(): void
{
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
    ]);
}

// --- Launching -------------------------------------------------------------

it('launches a detached drain as an argument vector, never a shell string', function () {
    expect((new QueueDrainLauncher)->command(2, 'abc123'))
        ->toBe(['setsid', '-f', PHP_BINARY, base_path('artisan'), 'queue:drain', '--generation=2', '--launch-owner=abc123']);
});

/** The `--option=value` arguments a fake launch would have passed. */
function launchedOptions(QueueDrainLauncher $launcher, int $index = -1): array
{
    $command = array_slice($launcher->spawned, $index, 1)[0];

    return collect(array_slice($command, 5))
        ->mapWithKeys(fn ($arg) => [explode('=', ltrim($arg, '-'), 2)[0] => explode('=', $arg, 2)[1]])
        ->all();
}

/** Run the drain a fake launch would have started, as that launch's process. */
function runLaunchedDrain(QueueDrainLauncher $launcher, int $index = -1): void
{
    $options = launchedOptions($launcher, $index);

    test()->artisan('queue:drain', [
        '--generation' => $options['generation'],
        '--launch-owner' => $options['launch-owner'],
    ])->assertSuccessful();
}

it('launches at most once per throttle window, across processes', function () {
    $launcher = fakeLauncher();

    expect($launcher->launch('test'))->toBe('launched')
        ->and($launcher->launch('test'))->toBe('throttled')
        ->and($launcher->spawned)->toHaveCount(1);

    $this->travel(QueueDrainLauncher::LAUNCH_THROTTLE_SECONDS + 1)->seconds();

    expect($launcher->launch('test'))->toBe('launched')
        ->and($launcher->spawned)->toHaveCount(2);
});

it('logs throttled launch attempts', function () {
    $launcher = fakeLauncher();
    $launcher->launch('first');
    Log::spy();

    expect($launcher->launch('second'))->toBe('throttled');

    Log::shouldHaveReceived('info')->once()->withArgs(fn ($message, $context) => $message === 'Queue drain launch throttled.'
        && $context === ['reason' => 'second', 'generation' => 1]);
});

it('retries a failed launch once, then logs an error without secrets, frees the throttle and leaves jobs queued', function (bool|Throwable $result, string $error) {
    Sleep::fake();
    Log::spy();
    queueAvailableJob();
    $launcher = fakeLauncher($result);

    expect($launcher->launch('test'))->toBe('failed')
        ->and($launcher->spawned)->toHaveCount(2)
        // Nothing started that would release it.
        ->and(Cache::lock(QueueDrainLauncher::LAUNCH_THROTTLE_KEY, 5)->get())->toBeTrue();

    Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $message === 'Queue drain launch failed; queued jobs wait for the next trigger.'
        && $context === ['reason' => 'test', 'error' => $error, 'available' => 1]);
    expect(DB::table('jobs')->count())->toBe(1);
})->with([
    'non-zero exit' => [false, 'non-zero exit'],
    'exception' => [fn () => new RuntimeException('secret-looking detail /var/www'), 'RuntimeException'],
]);

it('succeeds on the second try after a momentary launch failure', function () {
    Sleep::fake();
    $launcher = new class extends QueueDrainLauncher
    {
        public int $attempts = 0;

        protected function spawn(array $command): bool
        {
            return ++$this->attempts === 2;
        }
    };

    expect($launcher->launch('test'))->toBe('launched')
        ->and($launcher->attempts)->toBe(2);
});

it('does nothing when auto-drain is off', function () {
    config(['queue.auto_drain' => false]);
    $launcher = fakeLauncher();

    $launcher->jobQueued(new JobQueued('database', 'default', 1, 'job', '{}', null));
    app()->terminate();

    expect($launcher->spawned)->toBeEmpty();
});

it('schedules one launch for the end of a request that queues jobs', function () {
    config(['queue.auto_drain' => true]);
    $launcher = fakeLauncher();
    $event = new JobQueued('database', 'default', 1, 'job', '{}', null);

    $launcher->jobQueued($event);
    $launcher->jobQueued($event);

    expect($launcher->spawned)->toBeEmpty();

    app()->terminate();

    expect($launcher->spawned)->toHaveCount(1);
});

it('ignores jobs queued on other connections', function () {
    config(['queue.auto_drain' => true]);
    $launcher = fakeLauncher();

    $launcher->jobQueued(new JobQueued('sync', 'default', 1, 'job', '{}', null));
    app()->terminate();

    expect($launcher->spawned)->toBeEmpty();
});

// --- Draining --------------------------------------------------------------

it('runs one bounded worker and releases its lock', function () {
    $worker = fakeWorker();

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(1)
        ->and(Cache::lock(DrainQueueCommand::LOCK, 10)->get())->toBeTrue();
});

it('allows only one drain at a time', function () {
    $worker = fakeWorker();
    Cache::lock(DrainQueueCommand::LOCK, DrainQueueCommand::LOCK_SECONDS)->get();

    $this->artisan('queue:drain')->expectsOutput('Another queue drain is running.')->assertSuccessful();

    expect($worker->runs)->toBe(0);
});

it('recovers from a crashed drain once its lock expires', function () {
    $worker = fakeWorker();
    // Held by a drain that died without releasing it.
    Cache::lock(DrainQueueCommand::LOCK, DrainQueueCommand::LOCK_SECONDS)->get();

    $this->travel(DrainQueueCommand::LOCK_SECONDS + 1)->seconds();
    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(1);
});

it('releases the lock even when the worker fails', function () {
    fakeWorker(fn () => throw new RuntimeException('worker crashed'));

    expect(fn () => Artisan::call('queue:drain'))->toThrow(RuntimeException::class);
    expect(Cache::lock(DrainQueueCommand::LOCK, 10)->get())->toBeTrue();
});

it('takes one more round for work queued as the worker finished, and no more', function () {
    // Each run leaves a fresh available job behind, as if queued at the end.
    $worker = fakeWorker(function () {
        queueAvailableJob();

        return 0;
    });

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(DrainQueueCommand::MAX_ROUNDS);
});

it('stops after one round when the queue is empty', function () {
    $worker = fakeWorker();

    $this->artisan('queue:drain')->assertSuccessful();

    expect($worker->runs)->toBe(1);
});

it('bounds each worker run and keeps the lock longer than the run', function () {
    expect(QueueWorkerProcess::ARGUMENTS)->toContain('--stop-when-empty', '--max-time=120', '--max-jobs=50', '--tries=3', '--timeout=60')
        ->and(QueueWorkerProcess::TIMEOUT_SECONDS)->toBeGreaterThanOrEqual(120 + 300)
        ->and(DrainQueueCommand::LOCK_SECONDS)->toBeGreaterThan(QueueWorkerProcess::TIMEOUT_SECONDS);
});

// --- Throttle hand-off and continuation -----------------------------------

it('does not strand a job queued just after a drain finishes (regression)', function () {
    $launcher = fakeLauncher();
    fakeWorker();

    // A job is queued, its launch starts a drain, the drain empties the
    // queue and finishes — all inside the five-second throttle window.
    expect($launcher->launch('job-queued'))->toBe('launched');
    runLaunchedDrain($launcher);

    // Another job is queued straight away. It used to be throttled here,
    // and waited for the next scheduled run.
    queueAvailableJob();

    expect($launcher->launch('job-queued'))->toBe('launched')
        ->and($launcher->spawned)->toHaveCount(2);
});

it('continues work queued while the drain was finishing', function () {
    $launcher = fakeLauncher();
    // The worker empties the queue, then a job arrives before the drain's
    // final look (its own launch throttled, the drain lock still held).
    fakeWorker(function (int $run) use ($launcher) {
        if ($run === 1) {
            queueAvailableJob();
            expect($launcher->launch('job-queued'))->toBe('throttled');
        } else {
            DB::table('jobs')->delete(); // round two works it, as a real worker would
        }

        return 0;
    });

    $launcher->launch('job-queued');
    runLaunchedDrain($launcher);

    // Round two picked it up; nothing left, so no continuation.
    expect(DB::table('jobs')->count())->toBe(0)
        ->and($launcher->spawned)->toHaveCount(1);
});

it('never clears a newer launch\'s throttle', function () {
    $launcher = fakeLauncher();
    fakeWorker();

    $launcher->launch('old');
    $oldDrain = count($launcher->spawned) - 1;

    // The old launch's throttle lapses while its drain is still running,
    // and a newer launch takes it.
    $this->travel(QueueDrainLauncher::LAUNCH_THROTTLE_SECONDS + 1)->seconds();
    expect($launcher->launch('new'))->toBe('launched');

    // The old drain finishing must leave the newer throttle in place.
    runLaunchedDrain($launcher, $oldDrain);

    expect($launcher->launch('another'))->toBe('throttled');
});

it('frees its own throttle when another drain is already running', function () {
    $launcher = fakeLauncher();
    $worker = fakeWorker();
    Cache::lock(DrainQueueCommand::LOCK, DrainQueueCommand::LOCK_SECONDS)->get();

    $launcher->launch('job-queued');
    runLaunchedDrain($launcher);

    expect($worker->runs)->toBe(0)
        ->and($launcher->launch('next'))->toBe('launched');
});

it('launches one continuation when work remains, as the next generation', function () {
    $launcher = fakeLauncher();
    fakeWorker(function () {
        queueAvailableJob();

        return 0;
    });

    $launcher->launch('job-queued');
    runLaunchedDrain($launcher);

    expect($launcher->spawned)->toHaveCount(2)
        ->and(launchedOptions($launcher)['generation'])->toBe('2');
});

it('stops continuing at the generation limit and logs the remaining work', function () {
    $launcher = fakeLauncher();
    fakeWorker(function () {
        queueAvailableJob();

        return 0;
    });
    Log::spy();

    $this->artisan('queue:drain', ['--generation' => DrainQueueCommand::MAX_GENERATIONS])->assertSuccessful();

    expect($launcher->spawned)->toBeEmpty();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => str_starts_with($message, 'Queue drain continuation limit reached')
        && $context['generation'] === DrainQueueCommand::MAX_GENERATIONS);
});

it('bounds a continuation chain however much work keeps arriving', function () {
    $launcher = fakeLauncher();
    $worker = fakeWorker(function () {
        queueAvailableJob();

        return 0;
    });

    $launcher->launch('job-queued');
    // Follow the chain: run each launched drain as its process would.
    for ($i = 0; $i < count($launcher->spawned); $i++) {
        $this->travel(QueueDrainLauncher::LAUNCH_THROTTLE_SECONDS + 1)->seconds();
        runLaunchedDrain($launcher, $i);
    }

    expect($launcher->spawned)->toHaveCount(DrainQueueCommand::MAX_GENERATIONS)
        ->and($worker->runs)->toBe(DrainQueueCommand::MAX_GENERATIONS * DrainQueueCommand::MAX_ROUNDS);
});

// --- Retries and failed jobs (real worker, in-memory database) -------------

class QueueDrainTestFailingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public static int $attempts = 0;

    public function handle(): void
    {
        self::$attempts++;

        throw new RuntimeException('always fails');
    }
}

it('retries a failing job up to its tries, then records it in failed_jobs', function () {
    config(['queue.default' => 'database']);
    QueueDrainTestFailingJob::$attempts = 0;

    dispatch(new QueueDrainTestFailingJob);

    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--backoff' => 0]);

    expect(QueueDrainTestFailingJob::$attempts)->toBe(3)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);
});

// --- Scheduled-run endpoint ------------------------------------------------

it('refuses the scheduled-run endpoint without the cron token', function (?string $token) {
    config(['services.cron.token' => 'expected-token']);
    $launcher = fakeLauncher();

    $this->withHeaders(array_filter(['X-Cron-Token' => $token]))
        ->get(route('internal.run-scheduled-tasks'))
        ->assertForbidden();

    expect($launcher->spawned)->toBeEmpty();
})->with([null, 'wrong-token']);

it('runs the scheduler, launches a drain and reports only aggregates', function () {
    config(['services.cron.token' => 'expected-token']);
    $launcher = fakeLauncher();
    Artisan::partialMock()->shouldReceive('call')->once()->with('schedule:run')->andReturn(0);
    queueAvailableJob();

    $response = $this->withHeaders(['X-Cron-Token' => 'expected-token'])
        ->get(route('internal.run-scheduled-tasks'))
        ->assertOk()
        ->assertJson(['ok' => true, 'schedule_exit' => 0, 'drain' => 'launched', 'pending' => 1, 'available' => 1, 'failed_24h' => 0]);

    expect(array_keys($response->json()))->toBe(['ok', 'schedule_exit', 'drain', 'pending', 'available', 'oldest_pending_age_s', 'reserved', 'failed_24h'])
        ->and($launcher->spawned)->toHaveCount(1)
        // The queue is not worked inside the request.
        ->and(DB::table('jobs')->count())->toBe(1);
});

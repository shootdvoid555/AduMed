<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the idempotency guard in
 * database/migrations/2026_10_15_000000_encrypt_email_and_add_lookup_hash.php
 * against a real PostgreSQL connection — the guard's logic
 * (information_schema column-type inspection, raw `ALTER COLUMN TYPE`,
 * moving the unique constraint) has no equivalent on SQLite, so these
 * behaviors are only observable against Postgres. Same approach as
 * tests/Feature/Migrations/EncryptStudentAppointmentsClinicalFieldsIdempotencyTest.php
 * — see that file for the full rationale.
 *
 * Opt-in only: skipped entirely unless PGSQL_VERIFY_HOST (and friends) point
 * at a disposable PostgreSQL instance. Never run this against anything but
 * a disposable database — it repeatedly drops and recreates the table under
 * test.
 *
 *   docker run -d --rm -e POSTGRES_PASSWORD=verify_test_pw \
 *       -e POSTGRES_DB=adumed_verify -p 15434:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15434 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptEmailAndAddLookupHashIdempotencyTest.php
 */
function emailPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureEmailPgsqlVerifyConnection(): void
{
    config(['database.connections.pgsql_verify' => [
        'driver' => 'pgsql',
        'host' => getenv('PGSQL_VERIFY_HOST'),
        'port' => getenv('PGSQL_VERIFY_PORT') ?: '5432',
        'database' => getenv('PGSQL_VERIFY_DATABASE') ?: 'adumed_verify',
        'username' => getenv('PGSQL_VERIFY_USERNAME') ?: 'postgres',
        'password' => getenv('PGSQL_VERIFY_PASSWORD') ?: '',
        'charset' => 'utf8',
        'prefix' => '',
        'search_path' => 'public',
        'sslmode' => 'disable',
    ]]);

    DB::purge('pgsql_verify');
}

/**
 * Rebuilds minimal users/students/employees tables from scratch on
 * pgsql_verify, each with just the columns this migration reads/writes, at
 * the pre-migration shape (email varchar; unique only on users; no
 * email_hash yet). The migration under test always processes all three
 * tables in one up() call, so all three must exist even for a test that
 * only cares about one of them — students/employees are left empty, which
 * the migration handles as a trivial zero-row case.
 */
function freshLegacyUsersTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('students');
    $schema->dropIfExists('employees');
    $schema->dropIfExists('users');

    $schema->create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->timestamps();
    });

    $schema->create('students', function (Blueprint $table) {
        $table->unsignedInteger('student_number')->primary();
        $table->string('email')->nullable();
        $table->timestamps();
    });

    $schema->create('employees', function (Blueprint $table) {
        $table->unsignedInteger('employee_number')->primary();
        $table->string('email')->nullable();
        $table->timestamps();
    });
}

function insertVerifyUser(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('users')->insertGetId(array_merge([
        'name' => 'Staff User',
        'email' => 'staff@example.com',
        'password' => bcrypt('x'),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function insertVerifyStudent(array $overrides = []): int
{
    $attributes = array_merge([
        'student_number' => 900001,
        'email' => 'student@example.com',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides);

    DB::connection('pgsql_verify')->table('students')->insert($attributes);

    return $attributes['student_number'];
}

/**
 * Loads the migration under test and points its DB:: facade calls at
 * pgsql_verify by making it the default connection for the duration of the
 * call — the migration's own code always uses the bare DB:: facade.
 */
function invokeEmailMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_15_000000_encrypt_email_and_add_lookup_hash.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! emailPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureEmailPgsqlVerifyConnection();
    freshLegacyUsersTable();
});

it('converts normally, moving the unique constraint from email to email_hash', function () {
    $id = insertVerifyUser();

    invokeEmailMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();
    expect(Crypt::decryptString($raw->email))->toBe('staff@example.com')
        ->and($raw->email_hash)->toBe(hash_hmac('sha256', 'staff@example.com', (string) config('app.key')));

    $types = collect(DB::connection('pgsql_verify')->select(
        "SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'users' AND column_name IN ('email', 'email_hash')"
    ))->pluck('data_type', 'column_name');
    expect($types['email'])->toBe('text')
        ->and($types['email_hash'])->toBe('character varying');

    // The migration moves the unique guarantee via a raw CREATE UNIQUE INDEX,
    // not ALTER TABLE ADD CONSTRAINT, so it shows up in pg_indexes rather
    // than pg_constraint (a plain unique index isn't a named constraint).
    $indexes = collect(DB::connection('pgsql_verify')->select(
        "SELECT indexname FROM pg_indexes WHERE tablename = 'users'"
    ))->pluck('indexname');
    expect($indexes)->toContain('users_email_hash_unique')
        ->and($indexes)->not->toContain('users_email_unique');
});

it('normalizes a legacy empty-string email to null on a nullable column, matching EmailCast::set()', function () {
    $id = insertVerifyStudent(['email' => '']);

    invokeEmailMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('students')->where('student_number', $id)->first();
    expect($raw->email)->toBeNull()
        ->and($raw->email_hash)->toBeNull();
});

it('keeps a legacy empty-string email as encrypted (not null) on the NOT NULL users column', function () {
    $id = insertVerifyUser(['email' => '']);

    invokeEmailMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();
    expect($raw->email)->not->toBeNull()
        ->and(Crypt::decryptString($raw->email))->toBe('')
        ->and($raw->email_hash)->toBeNull();
});

it('skips safely on a second run when content is genuine ciphertext', function () {
    $id = insertVerifyUser();
    invokeEmailMigrationUp();

    $before = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();

    invokeEmailMigrationUp(); // second run: should be a safe no-op, not a re-encryption

    $after = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();

    expect($after->email)->toBe($before->email)
        ->and($after->email_hash)->toBe($before->email_hash)
        ->and(Crypt::decryptString($after->email))->toBe('staff@example.com');
});

it('fails clearly when email is text-typed but the content is plaintext', function () {
    $schema = Schema::connection('pgsql_verify');
    $schema->table('users', function (Blueprint $table) {
        $table->text('email')->change();
        $table->string('email_hash', 64)->nullable();
    });

    insertVerifyUser(); // content stays plaintext despite the widened column type

    expect(fn () => invokeEmailMigrationUp())
        ->toThrow(RuntimeException::class, 'does not decrypt');
});

it('fails clearly on a column type matching neither the pre- nor post-migration shape', function () {
    DB::connection('pgsql_verify')->statement('ALTER TABLE users ALTER COLUMN email TYPE integer USING NULL');

    expect(fn () => invokeEmailMigrationUp())
        ->toThrow(RuntimeException::class, 'unrecognized type');
});

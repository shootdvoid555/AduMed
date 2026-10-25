<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the idempotency guard in
 * database/migrations/2026_10_16_000003_encrypt_phone_numbers.php against a
 * real PostgreSQL connection — the guard's logic (information_schema
 * column-type inspection, raw `ALTER COLUMN TYPE`) has no equivalent on
 * SQLite. Same approach as
 * tests/Feature/Migrations/EncryptEmailAndAddLookupHashIdempotencyTest.php
 * — see that file for the full rationale.
 *
 * The scenario this file exists to cover beyond the generic conversion
 * path: a legacy empty-string phone value must normalize to null during
 * backfill, as the (since removed) encrypted phone cast did — unlike email,
 * all three phone columns are nullable, so there is no NOT-NULL exception
 * to carve out here.
 *
 * Opt-in only: skipped entirely unless PGSQL_VERIFY_HOST (and friends) point
 * at a disposable PostgreSQL instance. Never run this against anything but
 * a disposable database — it repeatedly drops and recreates the tables
 * under test.
 *
 *   docker run -d --rm -e POSTGRES_PASSWORD=verify_test_pw \
 *       -e POSTGRES_DB=adumed_verify -p 15436:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15436 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptPhoneNumbersIdempotencyTest.php
 */
function phonePgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configurePhonePgsqlVerifyConnection(): void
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
 * the pre-migration shape (phone varchar, nullable on all three). The
 * migration under test always processes all three tables in one up() call,
 * so all three must exist even for a test that only cares about one.
 */
function freshLegacyPhoneTables(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('students');
    $schema->dropIfExists('employees');
    $schema->dropIfExists('users');

    $schema->create('users', function (Blueprint $table) {
        $table->id();
        $table->string('phone')->nullable();
        $table->timestamps();
    });

    $schema->create('students', function (Blueprint $table) {
        $table->unsignedInteger('student_number')->primary();
        $table->string('phone')->nullable();
        $table->timestamps();
    });

    $schema->create('employees', function (Blueprint $table) {
        $table->unsignedBigInteger('employee_number')->primary();
        $table->string('phone')->nullable();
        $table->timestamps();
    });
}

function insertVerifyPhoneUser(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('users')->insertGetId(array_merge([
        'phone' => '09171234567',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function insertVerifyPhoneStudent(array $overrides = []): int
{
    $attributes = array_merge([
        'student_number' => 900001,
        'phone' => '09171234567',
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
function invokePhoneMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_16_000003_encrypt_phone_numbers.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! phonePgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configurePhonePgsqlVerifyConnection();
    freshLegacyPhoneTables();
});

it('converts normally when phone is pre-migration character varying', function () {
    $id = insertVerifyPhoneUser();

    invokePhoneMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();
    expect(Crypt::decryptString($raw->phone))->toBe('09171234567');

    $type = collect(DB::connection('pgsql_verify')->select(
        "SELECT data_type FROM information_schema.columns WHERE table_name = 'users' AND column_name = 'phone'"
    ))->first()?->data_type;
    expect($type)->toBe('text');
});

it('preserves an actual null phone value as null, not encrypted', function () {
    $id = insertVerifyPhoneUser(['phone' => null]);

    invokePhoneMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();
    expect($raw->phone)->toBeNull();
});

it('normalizes a legacy empty-string phone to null on every table, matching EncryptedPhoneCast::set()', function () {
    $userId = insertVerifyPhoneUser(['phone' => '']);
    $studentId = insertVerifyPhoneStudent(['phone' => '']);

    invokePhoneMigrationUp();

    $rawUser = DB::connection('pgsql_verify')->table('users')->where('id', $userId)->first();
    $rawStudent = DB::connection('pgsql_verify')->table('students')->where('student_number', $studentId)->first();

    expect($rawUser->phone)->toBeNull()
        ->and($rawStudent->phone)->toBeNull();
});

it('skips safely on a second run when content is genuine ciphertext', function () {
    $id = insertVerifyPhoneUser();
    invokePhoneMigrationUp();

    $before = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();

    invokePhoneMigrationUp(); // second run: should be a safe no-op, not a re-encryption

    $after = DB::connection('pgsql_verify')->table('users')->where('id', $id)->first();

    expect($after->phone)->toBe($before->phone)
        ->and(Crypt::decryptString($after->phone))->toBe('09171234567');
});

it('fails clearly when phone is text-typed but the content is plaintext', function () {
    $schema = Schema::connection('pgsql_verify');
    $schema->table('users', function (Blueprint $table) {
        $table->text('phone')->nullable()->change();
    });

    insertVerifyPhoneUser(); // content stays plaintext despite the widened column type

    expect(fn () => invokePhoneMigrationUp())
        ->toThrow(RuntimeException::class, 'does not decrypt');
});

it('fails clearly on a column type matching neither the pre- nor post-migration shape', function () {
    DB::connection('pgsql_verify')->statement('ALTER TABLE users ALTER COLUMN phone TYPE integer USING NULL');

    expect(fn () => invokePhoneMigrationUp())
        ->toThrow(RuntimeException::class, 'unrecognized type');
});

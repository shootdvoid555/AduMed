<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the idempotency guard in
 * database/migrations/2026_10_14_000000_encrypt_student_appointments_clinical_fields.php
 * against a real PostgreSQL connection, since the guard's logic
 * (information_schema column-type inspection, raw `ALTER COLUMN TYPE`) has
 * no equivalent on SQLite — the migration's own driver guard makes it a
 * no-op there, so these behaviors are only observable against Postgres.
 *
 * Opt-in only: skipped entirely unless PGSQL_VERIFY_HOST (and friends) point
 * at a disposable PostgreSQL instance. Never run this against anything but
 * a disposable database — it repeatedly drops and recreates the table under
 * test. Example (matches how this was verified manually during review):
 *
 *   docker run -d --rm -e POSTGRES_PASSWORD=verify_test_pw \
 *       -e POSTGRES_DB=adumed_verify -p 15433:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15433 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptStudentAppointmentsClinicalFieldsIdempotencyTest.php
 *
 * This file never touches the default test connection or any migration
 * file on disk — it builds a minimal `student_appointments` table directly
 * (just the columns this migration cares about) on a separate 'pgsql_verify'
 * connection, then instantiates the migration class and calls up() on it
 * directly, bypassing Artisan's migrator and the `migrations` history table
 * entirely. That table is irrelevant to what's under test here: up()'s
 * behavior given a schema+content state, not Laravel's bookkeeping around
 * whether a migration "has run" (already covered manually — see the review
 * report for the migrations-table removal scenarios).
 */
function pgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configurePgsqlVerifyConnection(): void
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
 * Rebuilds student_appointments from scratch on pgsql_verify with only the
 * columns this migration reads/writes, at the given pre-migration shape.
 * Callers mutate individual column types/content afterward to produce the
 * other scenario states.
 */
function freshLegacyAppointmentsTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('student_appointments');

    $schema->create('student_appointments', function (Blueprint $table) {
        $table->id();
        $table->unsignedInteger('student_number')->nullable();
        $table->string('status', 32)->default('pending');
        $table->string('reason', 500)->nullable();
        $table->string('chief_complaint', 500)->nullable();
        $table->text('additional_notes')->nullable();
        $table->text('rejection_note')->nullable();
        $table->json('consultation_vitals')->nullable();
        $table->json('consultation_symptoms')->nullable();
        $table->json('follow_up_plan')->nullable();
        $table->timestamps();
    });
}

function insertVerifyRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('student_appointments')->insertGetId(array_merge([
        'student_number' => 900001,
        'status' => 'completed',
        'reason' => 'Routine checkup',
        'chief_complaint' => 'Mild headache',
        'additional_notes' => 'Patient reports improvement.',
        'rejection_note' => null,
        'consultation_vitals' => json_encode(['temp' => '37.0']),
        'consultation_symptoms' => json_encode([['body_region' => 'Head', 'symptoms' => ['Headache']]]),
        'follow_up_plan' => json_encode(['instructions' => 'Rest']),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

/**
 * Loads the migration under test and points its DB:: facade calls at
 * pgsql_verify by making it the default connection for the duration of the
 * call. The migration's own code always uses the bare DB:: facade (matching
 * how every other migration in this codebase is written), so this is the
 * only way to redirect it without editing the migration itself.
 */
function invokeMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_14_000000_encrypt_student_appointments_clinical_fields.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! pgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configurePgsqlVerifyConnection();
    freshLegacyAppointmentsTable();
});

it('converts normally when all seven columns are at their pre-migration types', function () {
    $id = insertVerifyRow();

    invokeMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('student_appointments')->where('id', $id)->first();
    expect(Crypt::decrypt($raw->reason, false))->toBe('Routine checkup');

    $types = collect(DB::connection('pgsql_verify')->select(
        "SELECT column_name, data_type FROM information_schema.columns WHERE table_name = 'student_appointments' AND column_name IN ('reason', 'consultation_vitals')"
    ))->pluck('data_type', 'column_name');

    expect($types['reason'])->toBe('text')
        ->and($types['consultation_vitals'])->toBe('text');
});

it('skips safely when all seven columns are text and content is genuine ciphertext', function () {
    $id = insertVerifyRow();
    invokeMigrationUp(); // first run converts everything

    $before = DB::connection('pgsql_verify')->table('student_appointments')->where('id', $id)->first();

    invokeMigrationUp(); // second run: should be a safe no-op, not a re-encryption

    $after = DB::connection('pgsql_verify')->table('student_appointments')->where('id', $id)->first();

    expect($after->reason)->toBe($before->reason)
        ->and(Crypt::decrypt($after->reason, false))->toBe('Routine checkup');
});

it('fails clearly when all seven columns are text but the content is plaintext', function () {
    $schema = Schema::connection('pgsql_verify');
    $schema->table('student_appointments', function (Blueprint $table) {
        $table->text('reason')->nullable()->change();
        $table->text('chief_complaint')->nullable()->change();
        $table->text('consultation_vitals')->nullable()->change();
        $table->text('consultation_symptoms')->nullable()->change();
        $table->text('follow_up_plan')->nullable()->change();
    });

    insertVerifyRow(); // content stays plaintext despite the widened column types

    expect(fn () => invokeMigrationUp())
        ->toThrow(RuntimeException::class, 'does not decrypt');
});

it('fails clearly on a partial conversion instead of guessing', function () {
    $id = insertVerifyRow();

    // Simulate a partial prior run: only the JSON columns converted.
    $schema = Schema::connection('pgsql_verify');
    $schema->table('student_appointments', function (Blueprint $table) {
        $table->text('consultation_vitals')->nullable()->change();
        $table->text('consultation_symptoms')->nullable()->change();
        $table->text('follow_up_plan')->nullable()->change();
    });

    DB::connection('pgsql_verify')->table('student_appointments')->where('id', $id)->update([
        'consultation_vitals' => Crypt::encrypt(json_encode(['temp' => '37.0']), false),
        'consultation_symptoms' => Crypt::encrypt(json_encode([['body_region' => 'Head', 'symptoms' => ['Headache']]]), false),
        'follow_up_plan' => Crypt::encrypt(json_encode(['instructions' => 'Rest']), false),
    ]);

    expect(fn () => invokeMigrationUp())
        ->toThrow(RuntimeException::class, 'partial conversion detected');

    // Nothing should have been touched by the failed attempt.
    $raw = DB::connection('pgsql_verify')->table('student_appointments')->where('id', $id)->first();
    expect($raw->reason)->toBe('Routine checkup');
});

it('fails clearly on a column type matching neither the pre- nor post-migration shape', function () {
    $schema = Schema::connection('pgsql_verify');
    $schema->table('student_appointments', function (Blueprint $table) {
        $table->integer('reason_as_int')->nullable();
    });
    DB::connection('pgsql_verify')->statement('ALTER TABLE student_appointments DROP COLUMN reason');
    DB::connection('pgsql_verify')->statement('ALTER TABLE student_appointments RENAME COLUMN reason_as_int TO reason');

    insertVerifyRow(['reason' => null]);

    expect(fn () => invokeMigrationUp())
        ->toThrow(RuntimeException::class, 'unrecognized type');
});

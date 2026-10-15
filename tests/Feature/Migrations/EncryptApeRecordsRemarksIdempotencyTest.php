<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the content-based idempotency guard in
 * database/migrations/2026_10_16_000002_encrypt_ape_records_remarks.php
 * against a real PostgreSQL connection — remarks never changes column
 * type, so its classification logic (decrypt-probe over content) has no
 * SQLite equivalent to exercise. Same approach as
 * tests/Feature/Migrations/EncryptStudentAppointmentsClinicalFieldsIdempotencyTest.php
 * — see that file for the full rationale.
 *
 * Opt-in only: skipped entirely unless PGSQL_VERIFY_HOST (and friends) point
 * at a disposable PostgreSQL instance. Never run this against anything but
 * a disposable database.
 *
 *   docker run -d --rm -e POSTGRES_PASSWORD=verify_test_pw \
 *       -e POSTGRES_DB=adumed_verify -p 15438:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15438 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptApeRecordsRemarksIdempotencyTest.php
 */
function apeRemarksPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureApeRemarksPgsqlVerifyConnection(): void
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

function freshLegacyApeRecordsTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('ape_records');

    $schema->create('ape_records', function (Blueprint $table) {
        $table->id();
        $table->text('remarks')->nullable();
        $table->timestamps();
    });
}

function insertVerifyApeRecordRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('ape_records')->insertGetId(array_merge([
        'remarks' => 'Missing chest X-ray result.',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function invokeApeRemarksMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_16_000002_encrypt_ape_records_remarks.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! apeRemarksPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureApeRemarksPgsqlVerifyConnection();
    freshLegacyApeRecordsTable();
});

it('converts plaintext remarks to ciphertext', function () {
    $id = insertVerifyApeRecordRow();

    invokeApeRemarksMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('ape_records')->where('id', $id)->first();
    expect(Crypt::decrypt($raw->remarks, false))->toBe('Missing chest X-ray result.')
        ->and($raw->remarks)->not->toBe('Missing chest X-ray result.');
});

it('treats an all-null remarks table as a safe no-op on every run', function () {
    insertVerifyApeRecordRow(['remarks' => null]);

    invokeApeRemarksMigrationUp();
    invokeApeRemarksMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('ape_records')->first();
    expect($raw->remarks)->toBeNull();
});

it('skips safely on a second run when content is genuine ciphertext', function () {
    $id = insertVerifyApeRecordRow();
    invokeApeRemarksMigrationUp();

    $before = DB::connection('pgsql_verify')->table('ape_records')->where('id', $id)->first();

    invokeApeRemarksMigrationUp();

    $after = DB::connection('pgsql_verify')->table('ape_records')->where('id', $id)->first();

    expect($after->remarks)->toBe($before->remarks)
        ->and(Crypt::decrypt($after->remarks, false))->toBe('Missing chest X-ray result.');
});

it('fails clearly on genuinely mixed encrypted/plaintext content', function () {
    insertVerifyApeRecordRow(['remarks' => Crypt::encrypt('Already encrypted.', false)]);
    insertVerifyApeRecordRow(['remarks' => 'Still plaintext.']);

    expect(fn () => invokeApeRemarksMigrationUp())
        ->toThrow(RuntimeException::class, 'mixed encrypted/plaintext content detected');
});

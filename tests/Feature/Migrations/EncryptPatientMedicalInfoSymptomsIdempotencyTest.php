<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the content-based idempotency guard in
 * database/migrations/2026_10_16_000000_encrypt_patient_medical_infos_symptoms.php
 * against a real PostgreSQL connection — symptoms never changes column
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
 *       -e POSTGRES_DB=adumed_verify -p 15437:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15437 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptPatientMedicalInfoSymptomsIdempotencyTest.php
 */
function symptomsPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureSymptomsPgsqlVerifyConnection(): void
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

function freshLegacyPatientMedicalInfosTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('patient_medical_infos');

    $schema->create('patient_medical_infos', function (Blueprint $table) {
        $table->id();
        $table->text('symptoms')->nullable();
        $table->timestamps();
    });
}

function insertVerifySymptomsRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('patient_medical_infos')->insertGetId(array_merge([
        'symptoms' => 'Fever, cough, and body aches for two days.',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function invokeSymptomsMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_16_000000_encrypt_patient_medical_infos_symptoms.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! symptomsPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureSymptomsPgsqlVerifyConnection();
    freshLegacyPatientMedicalInfosTable();
});

it('converts plaintext symptoms to ciphertext', function () {
    $id = insertVerifySymptomsRow();

    invokeSymptomsMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('patient_medical_infos')->where('id', $id)->first();
    expect(Crypt::decrypt($raw->symptoms, false))->toBe('Fever, cough, and body aches for two days.')
        ->and($raw->symptoms)->not->toBe('Fever, cough, and body aches for two days.');
});

it('treats an all-null symptoms table as a safe no-op on every run', function () {
    insertVerifySymptomsRow(['symptoms' => null]);

    invokeSymptomsMigrationUp(); // first run
    invokeSymptomsMigrationUp(); // second run: must not throw

    $raw = DB::connection('pgsql_verify')->table('patient_medical_infos')->first();
    expect($raw->symptoms)->toBeNull();
});

it('skips safely on a second run when content is genuine ciphertext', function () {
    $id = insertVerifySymptomsRow();
    invokeSymptomsMigrationUp();

    $before = DB::connection('pgsql_verify')->table('patient_medical_infos')->where('id', $id)->first();

    invokeSymptomsMigrationUp();

    $after = DB::connection('pgsql_verify')->table('patient_medical_infos')->where('id', $id)->first();

    expect($after->symptoms)->toBe($before->symptoms)
        ->and(Crypt::decrypt($after->symptoms, false))->toBe('Fever, cough, and body aches for two days.');
});

it('fails clearly on genuinely mixed encrypted/plaintext content', function () {
    insertVerifySymptomsRow(['symptoms' => Crypt::encrypt('Already encrypted.', false)]);
    insertVerifySymptomsRow(['symptoms' => 'Still plaintext.']);

    expect(fn () => invokeSymptomsMigrationUp())
        ->toThrow(RuntimeException::class, 'mixed encrypted/plaintext content detected');
});

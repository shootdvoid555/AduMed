<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the idempotency/classification guard in
 * database/migrations/2026_10_16_000001_encrypt_dispensing_records_notes_and_items.php
 * against a real PostgreSQL connection — the guard's logic
 * (information_schema column-type inspection, raw `ALTER COLUMN TYPE`, the
 * reconcileStates() cross-column check) has no equivalent on SQLite. Same
 * approach as
 * tests/Feature/Migrations/EncryptStudentAppointmentsClinicalFieldsIdempotencyTest.php
 * — see that file for the full rationale.
 *
 * The central scenario this file exists to cover: dispensed_items can be
 * fully converted (type text) while every notes value is null — notes'
 * content-based classifier then has no evidence either way, and must defer
 * to dispensed_items' real signal rather than forcing a false
 * "partial conversion detected" throw on a legitimate rerun.
 *
 * Opt-in only: skipped entirely unless PGSQL_VERIFY_HOST (and friends) point
 * at a disposable PostgreSQL instance. Never run this against anything but
 * a disposable database — it repeatedly drops and recreates the table under
 * test.
 *
 *   docker run -d --rm -e POSTGRES_PASSWORD=verify_test_pw \
 *       -e POSTGRES_DB=adumed_verify -p 15435:5432 postgres:16-alpine
 *   PGSQL_VERIFY_HOST=127.0.0.1 PGSQL_VERIFY_PORT=15435 \
 *       PGSQL_VERIFY_DATABASE=adumed_verify PGSQL_VERIFY_USERNAME=postgres \
 *       PGSQL_VERIFY_PASSWORD=verify_test_pw php artisan test \
 *       tests/Feature/Migrations/EncryptDispensingRecordsNotesAndItemsIdempotencyTest.php
 */
function dispensingPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureDispensingPgsqlVerifyConnection(): void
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
 * Rebuilds dispensing_records from scratch on pgsql_verify with only the
 * columns this migration reads/writes, at the pre-migration shape
 * (dispensed_items json NOT NULL, notes text nullable — see
 * 2026_05_06_000001_create_dispensing_records_table.php). No FK columns:
 * the migration never touches student_number/employee_number, so they're
 * omitted to keep the verify table minimal.
 */
function freshLegacyDispensingRecordsTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('dispensing_records');

    $schema->create('dispensing_records', function (Blueprint $table) {
        $table->id();
        $table->text('notes')->nullable();
        $table->json('dispensed_items');
        $table->timestamps();
    });
}

function insertVerifyDispensingRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('dispensing_records')->insertGetId(array_merge([
        'notes' => 'Patient advised to take with food.',
        'dispensed_items' => json_encode([['id' => 1, 'name' => 'Paracetamol', 'quantity' => 2, 'unit' => 'tablet']]),
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

/**
 * Loads the migration under test and points its DB:: facade calls at
 * pgsql_verify by making it the default connection for the duration of the
 * call — the migration's own code always uses the bare DB:: facade.
 */
function invokeDispensingMigrationUp(): void
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        $migration = require base_path(
            'database/migrations/2026_10_16_000001_encrypt_dispensing_records_notes_and_items.php'
        );

        $migration->up();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

beforeEach(function () {
    if (! dispensingPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureDispensingPgsqlVerifyConnection();
    freshLegacyDispensingRecordsTable();
});

it('converts normally when dispensed_items is json and notes has real content', function () {
    $id = insertVerifyDispensingRow();

    invokeDispensingMigrationUp();

    $raw = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();
    expect(Crypt::decrypt($raw->notes, false))->toBe('Patient advised to take with food.');
    expect(json_decode(Crypt::decrypt($raw->dispensed_items, false), true))
        ->toBe([['id' => 1, 'name' => 'Paracetamol', 'quantity' => 2, 'unit' => 'tablet']]);

    $type = collect(DB::connection('pgsql_verify')->select(
        "SELECT data_type FROM information_schema.columns WHERE table_name = 'dispensing_records' AND column_name = 'dispensed_items'"
    ))->first()?->data_type;
    expect($type)->toBe('text');
});

it('converts normally with a mix of null and non-null notes on first run', function () {
    $withNotes = insertVerifyDispensingRow(['notes' => 'Monitor for allergic reaction.']);
    $withoutNotes = insertVerifyDispensingRow(['notes' => null]);

    invokeDispensingMigrationUp();

    $rawWith = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $withNotes)->first();
    $rawWithout = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $withoutNotes)->first();

    expect(Crypt::decrypt($rawWith->notes, false))->toBe('Monitor for allergic reaction.')
        ->and($rawWithout->notes)->toBeNull();
    expect(json_decode(Crypt::decrypt($rawWithout->dispensed_items, false), true))->toBeArray();
});

it('accepts an already-converted dispensed_items with all-null notes on a rerun, without throwing', function () {
    $id = insertVerifyDispensingRow(['notes' => null]);

    invokeDispensingMigrationUp(); // first run: converts dispensed_items; notes has nothing to convert

    $afterFirstRun = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();

    // This is the exact scenario the Finding A fix targets: dispensed_items
    // is now text (already_converted), every notes value is still null
    // (no_evidence) — a second run must be a safe no-op, not a thrown
    // "partial conversion detected" exception.
    invokeDispensingMigrationUp();

    $afterSecondRun = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();

    expect($afterSecondRun->dispensed_items)->toBe($afterFirstRun->dispensed_items)
        ->and($afterSecondRun->notes)->toBeNull();
    expect(json_decode(Crypt::decrypt($afterSecondRun->dispensed_items, false), true))
        ->toBe([['id' => 1, 'name' => 'Paracetamol', 'quantity' => 2, 'unit' => 'tablet']]);
});

it('skips safely on a second run when dispensed_items and notes both already hold real ciphertext', function () {
    $id = insertVerifyDispensingRow();
    invokeDispensingMigrationUp();

    $before = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();

    invokeDispensingMigrationUp(); // second run: should be a safe no-op, not a re-encryption

    $after = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();

    expect($after->notes)->toBe($before->notes)
        ->and($after->dispensed_items)->toBe($before->dispensed_items)
        ->and(Crypt::decrypt($after->notes, false))->toBe('Patient advised to take with food.');
});

it('fails clearly on genuinely mixed encrypted/plaintext notes content, regardless of dispensed_items state', function () {
    $encryptedId = insertVerifyDispensingRow(['notes' => Crypt::encrypt('Already encrypted note.', false)]);
    $plaintextId = insertVerifyDispensingRow(['notes' => 'Still plaintext note.']);

    // Put dispensed_items in the already-converted shape so this test
    // isolates notes' own ambiguity rather than a dispensed_items mismatch.
    $schema = Schema::connection('pgsql_verify');
    $schema->table('dispensing_records', function (Blueprint $table) {
        $table->text('dispensed_items')->change();
    });
    DB::connection('pgsql_verify')->table('dispensing_records')->whereIn('id', [$encryptedId, $plaintextId])
        ->update(['dispensed_items' => Crypt::encrypt(json_encode(['x']), false)]);

    expect(fn () => invokeDispensingMigrationUp())
        ->toThrow(RuntimeException::class, 'mixed encrypted/plaintext content detected');

    // Nothing should have been touched by the failed attempt.
    $raw = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $plaintextId)->first();
    expect($raw->notes)->toBe('Still plaintext note.');
});

it('fails clearly on a genuine partial conversion where notes is encrypted but dispensed_items is still json', function () {
    $id = insertVerifyDispensingRow(['notes' => Crypt::encrypt('Pre-encrypted note somehow.', false)]);

    expect(fn () => invokeDispensingMigrationUp())
        ->toThrow(RuntimeException::class, 'partial conversion detected');

    // Nothing should have been touched by the failed attempt.
    $raw = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();
    expect(Crypt::decrypt($raw->notes, false))->toBe('Pre-encrypted note somehow.');
    expect(json_decode($raw->dispensed_items, true))->toBeArray();
});

it('fails clearly when dispensed_items is text-typed but the content is plaintext', function () {
    // notes is null so this test isolates dispensed_items' own
    // already-converted-but-undecryptable state — a non-null notes value
    // here would surface as a cross-column "partial conversion detected"
    // instead (both columns would carry a real, disagreeing signal), which
    // is covered separately above.
    $id = insertVerifyDispensingRow(['notes' => null]);

    $schema = Schema::connection('pgsql_verify');
    $schema->table('dispensing_records', function (Blueprint $table) {
        $table->text('dispensed_items')->change();
    });
    // Content stays plaintext JSON despite the widened column type.

    expect(fn () => invokeDispensingMigrationUp())
        ->toThrow(RuntimeException::class, 'does not decrypt');

    $raw = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();
    expect(json_decode($raw->dispensed_items, true))->toBeArray();
});

it('fails clearly on a dispensed_items type matching neither the pre- nor post-migration shape', function () {
    // No row inserted: dispensed_items is NOT NULL, so casting existing
    // content to integer via USING NULL would itself violate that
    // constraint. This test only needs the column's type to be
    // unrecognized — classification happens before any row is read for
    // content, matching the equivalent email-migration test.
    DB::connection('pgsql_verify')->statement(
        'ALTER TABLE dispensing_records ALTER COLUMN dispensed_items TYPE integer USING NULL'
    );

    expect(fn () => invokeDispensingMigrationUp())
        ->toThrow(RuntimeException::class, 'unrecognized type');
});

it('rejects a dispensed_items value that is not a valid JSON array during conversion, before any write', function () {
    $id = insertVerifyDispensingRow(['dispensed_items' => json_encode('not an array')]);

    expect(fn () => invokeDispensingMigrationUp())
        ->toThrow(RuntimeException::class, 'is not a valid JSON array');

    // Column type must remain untouched — the exception fired during
    // preflight, before the ALTER COLUMN TYPE statement ever ran.
    $type = collect(DB::connection('pgsql_verify')->select(
        "SELECT data_type FROM information_schema.columns WHERE table_name = 'dispensing_records' AND column_name = 'dispensed_items'"
    ))->first()?->data_type;
    expect($type)->toBe('json');

    $raw = DB::connection('pgsql_verify')->table('dispensing_records')->where('id', $id)->first();
    expect($raw->dispensed_items)->toBe(json_encode('not an array'));
});

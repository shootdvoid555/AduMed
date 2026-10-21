<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the rename/transform migration in
 * database/migrations/2026_10_22_000000_convert_clinic_foot_traffic_counters_to_traffic_statuses.php
 * against a real PostgreSQL connection — SQLite (the default test
 * connection) has no ALTER TABLE ADD CONSTRAINT support and this migration's
 * CHECK-constraint statements are themselves pgsql-only no-ops on every other
 * driver, so there is nothing to exercise there. Same opt-in approach as
 * tests/Feature/Migrations/EncryptApeRecordsRemarksIdempotencyTest.php and
 * the counter feature's own (now-removed) equivalent test — see either for
 * the full rationale.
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
 *       tests/Feature/Migrations/ClinicTrafficStatusCheckConstraintTest.php
 */
function trafficStatusPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureTrafficStatusPgsqlVerifyConnection(): void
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

/** Mirrors the pre-revision counter table exactly, including its own CHECK constraint. */
function freshFootTrafficCountersVerifyTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('clinic_foot_traffic_counters');
    $schema->dropIfExists('clinic_traffic_statuses');

    $schema->create('clinic_foot_traffic_counters', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('clinic_id')->unique();
        $table->unsignedInteger('current_count')->default(0);
        $table->unsignedBigInteger('updated_by_user_id')->nullable();
        $table->timestamps();
    });

    DB::connection('pgsql_verify')->statement(
        'ALTER TABLE clinic_foot_traffic_counters ADD CONSTRAINT '.
        'clinic_foot_traffic_counters_current_count_nonnegative_check CHECK (current_count >= 0)'
    );
}

function insertVerifyCounterRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->insertGetId(array_merge([
        'clinic_id' => 1,
        'current_count' => 4,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function withTrafficStatusVerifyDefaultConnection(callable $callback): mixed
{
    $previousDefault = config('database.default');

    config(['database.default' => 'pgsql_verify']);
    DB::setDefaultConnection('pgsql_verify');

    try {
        return $callback();
    } finally {
        config(['database.default' => $previousDefault]);
        DB::setDefaultConnection($previousDefault);
    }
}

function loadTrafficStatusConversionMigration(): object
{
    return require base_path(
        'database/migrations/2026_10_22_000000_convert_clinic_foot_traffic_counters_to_traffic_statuses.php'
    );
}

function invokeTrafficStatusConversionUp(): void
{
    withTrafficStatusVerifyDefaultConnection(function () {
        loadTrafficStatusConversionMigration()->up();
    });
}

function invokeTrafficStatusConversionDown(): void
{
    withTrafficStatusVerifyDefaultConnection(function () {
        loadTrafficStatusConversionMigration()->down();
    });
}

beforeEach(function () {
    if (! trafficStatusPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureTrafficStatusPgsqlVerifyConnection();
    freshFootTrafficCountersVerifyTable();
});

it('renames the table, drops current_count, and adds the status column with existing rows defaulted to low', function () {
    $id = insertVerifyCounterRow(['clinic_id' => 1, 'current_count' => 4]);

    invokeTrafficStatusConversionUp();

    expect(Schema::connection('pgsql_verify')->hasTable('clinic_foot_traffic_counters'))->toBeFalse()
        ->and(Schema::connection('pgsql_verify')->hasTable('clinic_traffic_statuses'))->toBeTrue()
        ->and(Schema::connection('pgsql_verify')->hasColumn('clinic_traffic_statuses', 'current_count'))->toBeFalse();

    $row = DB::connection('pgsql_verify')->table('clinic_traffic_statuses')->where('id', $id)->first();
    expect($row->status)->toBe('low')
        ->and($row->clinic_id)->toBe(1);
});

it('drops the obsolete nonnegative constraint as part of the conversion', function () {
    invokeTrafficStatusConversionUp();

    // The old constraint referenced current_count, which no longer exists;
    // confirm the migration itself dropped it rather than leaving a dangling
    // constraint (which would make this assertion moot either way, but the
    // absence of the column alone doesn't prove the constraint was handled
    // explicitly rather than erroring silently).
    $constraints = DB::connection('pgsql_verify')->select(
        "SELECT conname FROM pg_constraint WHERE conname = 'clinic_foot_traffic_counters_current_count_nonnegative_check'"
    );

    expect($constraints)->toBeEmpty();
});

it('rejects a status value outside the allowed set once converted', function () {
    insertVerifyCounterRow(['clinic_id' => 2]);
    invokeTrafficStatusConversionUp();

    expect(fn () => DB::connection('pgsql_verify')->table('clinic_traffic_statuses')
        ->where('clinic_id', 2)
        ->update(['status' => 'panic']))
        ->toThrow(QueryException::class, 'clinic_traffic_statuses_status_allowed_check');

    expect(DB::connection('pgsql_verify')->table('clinic_traffic_statuses')->where('clinic_id', 2)->value('status'))->toBe('low');
});

it('accepts all four permitted status values once converted', function () {
    insertVerifyCounterRow(['clinic_id' => 3]);
    invokeTrafficStatusConversionUp();

    foreach (['low', 'moderate', 'slightly_crowded', 'overcrowded'] as $status) {
        DB::connection('pgsql_verify')->table('clinic_traffic_statuses')->where('clinic_id', 3)->update(['status' => $status]);
        expect(DB::connection('pgsql_verify')->table('clinic_traffic_statuses')->where('clinic_id', 3)->value('status'))->toBe($status);
    }
});

it('restores the original table, column, and nonnegative constraint on rollback', function () {
    $id = insertVerifyCounterRow(['clinic_id' => 4, 'current_count' => 7]);

    invokeTrafficStatusConversionUp();
    invokeTrafficStatusConversionDown();

    expect(Schema::connection('pgsql_verify')->hasTable('clinic_traffic_statuses'))->toBeFalse()
        ->and(Schema::connection('pgsql_verify')->hasTable('clinic_foot_traffic_counters'))->toBeTrue()
        ->and(Schema::connection('pgsql_verify')->hasColumn('clinic_foot_traffic_counters', 'status'))->toBeFalse();

    // Structural rollback only: the row survives, but its original numeric
    // value is not recoverable from a category — it reverts to 0, exactly
    // as documented in the migration's down() docblock.
    $row = DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $id)->first();
    expect($row->current_count)->toBe(0);

    expect(fn () => DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')
        ->where('id', $id)
        ->update(['current_count' => -1]))
        ->toThrow(QueryException::class, 'clinic_foot_traffic_counters_current_count_nonnegative_check');
});

it('is safe to run up and down more than once in sequence', function () {
    insertVerifyCounterRow(['clinic_id' => 5]);

    invokeTrafficStatusConversionUp();
    invokeTrafficStatusConversionDown();
    invokeTrafficStatusConversionUp();

    expect(Schema::connection('pgsql_verify')->hasTable('clinic_traffic_statuses'))->toBeTrue()
        ->and(DB::connection('pgsql_verify')->table('clinic_traffic_statuses')->where('clinic_id', 5)->value('status'))->toBe('low');
});

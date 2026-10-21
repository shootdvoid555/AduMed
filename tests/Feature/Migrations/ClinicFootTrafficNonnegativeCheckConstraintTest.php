<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exercises the CHECK constraint added in
 * database/migrations/2026_10_21_000001_add_nonnegative_check_to_clinic_foot_traffic_counters_table.php
 * against a real PostgreSQL connection — SQLite (the default test
 * connection) has no ALTER TABLE ADD CONSTRAINT support, and the migration
 * itself is a no-op on every non-pgsql driver, so there is nothing to
 * exercise there. Same opt-in approach as
 * tests/Feature/Migrations/EncryptApeRecordsRemarksIdempotencyTest.php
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
 *       tests/Feature/Migrations/ClinicFootTrafficNonnegativeCheckConstraintTest.php
 */
function footTrafficPgsqlVerifyAvailable(): bool
{
    return (string) getenv('PGSQL_VERIFY_HOST') !== '';
}

function configureFootTrafficPgsqlVerifyConnection(): void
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

/** Mirrors the real table shape without clinics/users FKs, which this constraint does not touch. */
function freshFootTrafficCountersVerifyTable(): void
{
    $schema = Schema::connection('pgsql_verify');

    $schema->dropIfExists('clinic_foot_traffic_counters');

    $schema->create('clinic_foot_traffic_counters', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('clinic_id')->unique();
        $table->unsignedInteger('current_count')->default(0);
        $table->unsignedBigInteger('updated_by_user_id')->nullable();
        $table->timestamps();
    });
}

function insertVerifyFootTrafficRow(array $overrides = []): int
{
    return DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->insertGetId(array_merge([
        'clinic_id' => 1,
        'current_count' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

function withFootTrafficVerifyDefaultConnection(callable $callback): mixed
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

function invokeFootTrafficCheckMigrationUp(): void
{
    withFootTrafficVerifyDefaultConnection(function () {
        $migration = require base_path(
            'database/migrations/2026_10_21_000001_add_nonnegative_check_to_clinic_foot_traffic_counters_table.php'
        );

        $migration->up();
    });
}

function invokeFootTrafficCheckMigrationDown(): void
{
    withFootTrafficVerifyDefaultConnection(function () {
        $migration = require base_path(
            'database/migrations/2026_10_21_000001_add_nonnegative_check_to_clinic_foot_traffic_counters_table.php'
        );

        $migration->down();
    });
}

beforeEach(function () {
    if (! footTrafficPgsqlVerifyAvailable()) {
        $this->markTestSkipped(
            'Requires a disposable PostgreSQL instance. Set PGSQL_VERIFY_HOST (and '
            .'PGSQL_VERIFY_PORT/DATABASE/USERNAME/PASSWORD as needed) to run this file — see the '
            .'class docblock for a docker one-liner. Never point this at anything but a disposable database.'
        );
    }

    configureFootTrafficPgsqlVerifyConnection();
    freshFootTrafficCountersVerifyTable();
    invokeFootTrafficCheckMigrationUp();
});

it('rejects inserting a negative current_count once the constraint is in place', function () {
    expect(fn () => insertVerifyFootTrafficRow(['clinic_id' => 1, 'current_count' => -1]))
        ->toThrow(QueryException::class, 'clinic_foot_traffic_counters_current_count_nonnegative_check');

    expect(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->count())->toBe(0);
});

it('rejects updating an existing row to a negative current_count', function () {
    $id = insertVerifyFootTrafficRow(['clinic_id' => 2, 'current_count' => 3]);

    expect(fn () => DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $id)->update(['current_count' => -5]))
        ->toThrow(QueryException::class, 'clinic_foot_traffic_counters_current_count_nonnegative_check');

    expect(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $id)->value('current_count'))->toBe(3);
});

it('still allows zero and positive values after the constraint is added', function () {
    $zeroId = insertVerifyFootTrafficRow(['clinic_id' => 3, 'current_count' => 0]);
    $positiveId = insertVerifyFootTrafficRow(['clinic_id' => 4, 'current_count' => 42]);

    expect(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $zeroId)->value('current_count'))->toBe(0)
        ->and(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $positiveId)->value('current_count'))->toBe(42);
});

it('removes only the constraint on rollback, leaving the table and its data intact', function () {
    $id = insertVerifyFootTrafficRow(['clinic_id' => 5, 'current_count' => 7]);

    invokeFootTrafficCheckMigrationDown();

    // The constraint is gone...
    $negativeId = insertVerifyFootTrafficRow(['clinic_id' => 6, 'current_count' => -9]);
    expect(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $negativeId)->value('current_count'))->toBe(-9);

    // ...but the table and the row inserted before the rollback are untouched.
    expect(Schema::connection('pgsql_verify')->hasTable('clinic_foot_traffic_counters'))->toBeTrue()
        ->and(DB::connection('pgsql_verify')->table('clinic_foot_traffic_counters')->where('id', $id)->value('current_count'))->toBe(7);
});

it('is safe to roll back when the constraint was never applied', function () {
    // down() runs twice in a row: the second call must not error even though
    // the first already dropped the constraint (DROP CONSTRAINT IF EXISTS).
    invokeFootTrafficCheckMigrationDown();

    expect(fn () => invokeFootTrafficCheckMigrationDown())->not->toThrow(Throwable::class);
});

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backs the "never negative" rule with a real database constraint, not just
 * the controller's atomic UPDATE guard. PostgreSQL has no native unsigned
 * integer type, so the column's `unsignedInteger` cast alone enforces
 * nothing there — this adds the enforcement PostgreSQL actually has.
 *
 * Only PostgreSQL is targeted (mirrors the driver check already used in
 * 2026_10_18_000002_create_analytics_audit_logs_table.php): SQLite, used in
 * tests, has no ALTER TABLE ADD CONSTRAINT support, and this app's other
 * configured drivers (mysql/mariadb/sqlsrv) are not in active use.
 *
 * If any row already violates the constraint, PostgreSQL rejects this
 * migration outright during validation — it will not run, and no data is
 * silently rewritten. That violation must be fixed by hand before retrying.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'clinic_foot_traffic_counters_current_count_nonnegative_check';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            'ALTER TABLE clinic_foot_traffic_counters '.
            'ADD CONSTRAINT '.self::CONSTRAINT.' CHECK (current_count >= 0)'
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            'ALTER TABLE clinic_foot_traffic_counters DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT
        );
    }
};

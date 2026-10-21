<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the numeric foot-traffic counter with a staff-selected categorical
 * status. Renames clinic_foot_traffic_counters to clinic_traffic_statuses in
 * place rather than creating a new table and copying rows: there is at most
 * one row per clinic, a rename preserves each row's identity and its
 * updated_by_user_id/timestamps exactly, and it's a single reversible
 * operation instead of a create+copy+drop sequence.
 *
 * clinic_foot_traffic_counters and its nonnegative CHECK constraint were
 * added in 2026_10_21_000000/000001, already pushed to origin — this
 * migration only builds on top of them, it does not edit them.
 *
 * Status values have no numeric equivalent, so every pre-existing row
 * (including the one live test row at the time this was written) is set to
 * 'low' rather than attempting any current_count -> status mapping. That is
 * a deliberate, not a silent, choice — see the up() body.
 */
return new class extends Migration
{
    private const OLD_CONSTRAINT = 'clinic_foot_traffic_counters_current_count_nonnegative_check';

    private const NEW_CONSTRAINT = 'clinic_traffic_statuses_status_allowed_check';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE clinic_foot_traffic_counters DROP CONSTRAINT IF EXISTS '.self::OLD_CONSTRAINT);
        }

        Schema::rename('clinic_foot_traffic_counters', 'clinic_traffic_statuses');

        Schema::table('clinic_traffic_statuses', function (Blueprint $table) {
            $table->string('status')->default('low')->after('clinic_id');
        });

        // Explicit, not relied on implicitly via the column default above:
        // every existing row (numeric counter data has no status equivalent)
        // becomes 'low'. Staff are expected to set the real current status
        // themselves once this ships — the same posture the original feature
        // took when a branch had never been reported on (defaulted to 0).
        DB::table('clinic_traffic_statuses')->update(['status' => 'low']);

        Schema::table('clinic_traffic_statuses', function (Blueprint $table) {
            $table->dropColumn('current_count');
        });

        if ($driver === 'pgsql') {
            DB::statement(
                'ALTER TABLE clinic_traffic_statuses ADD CONSTRAINT '.self::NEW_CONSTRAINT.
                " CHECK (status IN ('low','moderate','slightly_crowded','overcrowded'))"
            );
        }
    }

    /**
     * Restores the old table name, column and constraint. This is a
     * structural rollback only: the specific status each row held is not
     * translated back into a current_count value (there is no meaningful
     * reverse mapping from a category to a number), so every row reverts to
     * current_count = 0, exactly as if it were new. That loss is inherent to
     * this feature change, not something this method is trying to hide.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE clinic_traffic_statuses DROP CONSTRAINT IF EXISTS '.self::NEW_CONSTRAINT);
        }

        Schema::table('clinic_traffic_statuses', function (Blueprint $table) {
            $table->unsignedInteger('current_count')->default(0)->after('clinic_id');
        });

        Schema::table('clinic_traffic_statuses', function (Blueprint $table) {
            $table->dropColumn('status');
        });

        Schema::rename('clinic_traffic_statuses', 'clinic_foot_traffic_counters');

        if ($driver === 'pgsql') {
            DB::statement(
                'ALTER TABLE clinic_foot_traffic_counters ADD CONSTRAINT '.self::OLD_CONSTRAINT.
                ' CHECK (current_count >= 0)'
            );
        }
    }
};

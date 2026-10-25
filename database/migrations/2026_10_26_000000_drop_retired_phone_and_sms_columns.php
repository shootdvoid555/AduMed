<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 2 of retiring SMS and phone numbers. Stage 1 stopped every read and
 * write of these columns, so dropping them now changes no behaviour.
 *
 * Destructive by design: the encrypted phone numbers and SMS opt-out flags
 * are deleted, and down() recreates the columns empty — it cannot bring the
 * data back. Take a database backup before this runs in production.
 *
 * Also removes per-staff overrides for the deleted api_testing permission.
 * Nothing checks that key any more, so the rows are inert; this just stops
 * them lingering in the table.
 *
 * Each drop is guarded by hasColumn so a partially applied run (or an
 * environment that never had a column) does not fail on retry.
 */
return new class extends Migration
{
    private const PHONE_TABLES = ['users', 'students', 'employees'];

    private const OPT_OUT_TABLES = ['students', 'employees'];

    public function up(): void
    {
        foreach (self::PHONE_TABLES as $table) {
            if (Schema::hasColumn($table, 'phone')) {
                Schema::table($table, function (Blueprint $table) {
                    $table->dropColumn('phone');
                });
            }
        }

        foreach (self::OPT_OUT_TABLES as $table) {
            if (Schema::hasColumn($table, 'sms_opt_out')) {
                Schema::table($table, function (Blueprint $table) {
                    $table->dropColumn('sms_opt_out');
                });
            }
        }

        DB::table('clinic_staff_permissions')->where('permission_key', 'api_testing')->delete();
    }

    public function down(): void
    {
        foreach (self::PHONE_TABLES as $table) {
            if (! Schema::hasColumn($table, 'phone')) {
                Schema::table($table, function (Blueprint $table) {
                    // text, matching the post-encryption column type.
                    $table->text('phone')->nullable();
                });
            }
        }

        foreach (self::OPT_OUT_TABLES as $table) {
            if (! Schema::hasColumn($table, 'sms_opt_out')) {
                Schema::table($table, function (Blueprint $table) {
                    $table->boolean('sms_opt_out')->default(false);
                });
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Set when clinic staff choose a patient's password, cleared when the
     * patient sets their own. Kept apart from must_change_password, which
     * means "never activated" and is what makes an activation link
     * single-use: reusing that flag for a staff reset would make an
     * already-used link valid again. Defaults to false, so no backfill.
     */
    public function up(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->boolean('password_change_required')->default(false)->after('must_change_password');
            });
        }
    }

    public function down(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('password_change_required');
            });
        }
    }
};

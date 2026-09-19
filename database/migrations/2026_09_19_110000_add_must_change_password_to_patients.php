<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit "must change the staff-assigned password" flag for patients.
 *
 * The profile-completion gate used to infer this from a missing birthdate,
 * which stopped working once registration started collecting one. Defaults to
 * false so existing patients are not prompted; registration sets it to true.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['students', 'employees'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};

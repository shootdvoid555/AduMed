<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registration revisions:
 *
 *  - Both rosters gain a name suffix (Jr, III, ...), which until now had to be
 *    jammed into the last name.
 *  - Students gain an athlete flag and the sport they represent, mirroring the
 *    existing is_student_assistant / student_assistant_department pair. A
 *    student can be both, so the two are independent.
 *  - employees.role is dropped. It was only ever filled in by the dev seeder
 *    and the clinic does not use it.
 *
 * Column changes are guarded so this is safe to re-run and safe against a
 * database that has drifted from the migration history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'suffix')) {
                $table->string('suffix', 20)->nullable()->after('last_name');
            }

            if (! Schema::hasColumn('students', 'is_athlete')) {
                $table->boolean('is_athlete')->default(false);
            }

            if (! Schema::hasColumn('students', 'sport')) {
                $table->string('sport')->nullable();
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'suffix')) {
                $table->string('suffix', 20)->nullable()->after('last_name');
            }

            if (Schema::hasColumn('employees', 'role')) {
                $table->dropColumn('role');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['suffix', 'is_athlete', 'sport']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('suffix');
            // Restored empty: the dropped values are not recoverable here.
            $table->string('role')->nullable();
        });
    }
};

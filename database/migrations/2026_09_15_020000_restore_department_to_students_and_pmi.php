<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Re-adds `department`, which was dropped from students/patient_medical_infos by
 * an uncommitted ad-hoc migration (2026_09_15_000001_drop_department_from_students_and_pmi)
 * that ran directly against the database. Restores the intended three-level shape
 * (college -> department -> program) established by
 * 2026_09_14_000001_restore_department_and_add_program. Guarded so it's safe to
 * re-run / safe on a fresh DB that never had the column dropped.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['students', 'patient_medical_infos'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasColumn($table, 'department')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->string('department')->nullable()->after('college');
                });
            }
        }

        // The undocumented drop migration left a row behind for a file that no
        // longer exists, which would make migrate:status and any rollback
        // incoherent.
        DB::table('migrations')
            ->where('migration', '2026_09_15_000001_drop_department_from_students_and_pmi')
            ->delete();
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasColumn($table, 'department')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('department');
                });
            }
        }
    }
};

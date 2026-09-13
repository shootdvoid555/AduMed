<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settle the students/patient_medical_infos affiliation columns on the intended
 * three-level shape:
 *
 *   College of Engineering  ->  Civil Engineering  ->  BS Civil Engineering
 *   college                     department             program
 *
 * This has to cope with two different starting states, because an earlier
 * migration renamed department -> program and reached production before it was
 * reverted. It ran there and nowhere else, so:
 *
 *   - A fresh database still has `department` and no `program`: just add program.
 *   - Production has `program` (holding the old department values) and no
 *     `department`: add department back, move the values into it, and leave
 *     program empty for the new course-of-study field.
 *
 * Every step is guarded on the columns actually present, so this is safe to run
 * against either, and safe to re-run.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['students', 'patient_medical_infos'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            $hadProgram = Schema::hasColumn($table, 'program');
            $hasDepartment = Schema::hasColumn($table, 'department');

            if (! $hasDepartment) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->string('department')->nullable()->after('college');
                });

                // program is carrying what department used to hold; put it back.
                if ($hadProgram) {
                    DB::table($table)->update([
                        'department' => DB::raw('program'),
                        'program' => null,
                    ]);
                }
            }

            if (! $hadProgram) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->string('program')->nullable()->after('department');
                });
            }
        }

        // The reverted rename left a row behind for a file that no longer
        // exists, which would make migrate:status and any rollback incoherent.
        DB::table('migrations')
            ->where('migration', '2026_09_14_000001_rename_student_department_to_program')
            ->delete();
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasColumn($table, 'program')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('program');
                });
            }
        }
    }
};

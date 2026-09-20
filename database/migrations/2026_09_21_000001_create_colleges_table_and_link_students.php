<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Student colleges become a controlled list.
 *
 * `students.college` was free text, so one college could be stored several
 * ways. Existing values are matched to the canonical names case-insensitively
 * (that alone resolves the all-caps variants); nothing is guessed beyond that.
 * The old text moves to `legacy_college` rather than being dropped, so a value
 * that matches no college is preserved for staff to reassign — its
 * `college_id` is simply left null, which is what "no college" already meant.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const COLLEGES = [
        'College of Architecture',
        'College of Business Administration',
        'College of Computing and Information Technology',
        'College of Education and Liberal Arts',
        'College of Engineering',
        'College of Law',
        'College of Nursing',
        'College of Pharmacy',
        'College of Science',
        'Graduate School',
        'St. Vincent School of Theology',
    ];

    public function up(): void
    {
        Schema::create('colleges', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (self::COLLEGES as $name) {
            DB::table('colleges')->insert([
                'name' => $name,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // The index is built on the text column, so it goes before the rename.
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_enrolled_college_dept_idx');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('college', 'legacy_college');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('college_id')->nullable()->after('legacy_college')->constrained('colleges');
            $table->index(['is_enrolled', 'college_id', 'department'], 'students_enrolled_college_dept_idx');
        });

        foreach (DB::table('colleges')->get(['id', 'name']) as $college) {
            DB::table('students')
                ->whereRaw('LOWER(TRIM(legacy_college)) = ?', [mb_strtolower($college->name)])
                ->update(['college_id' => $college->id]);
        }

        $unmapped = DB::table('students')
            ->whereNull('college_id')
            ->whereNotNull('legacy_college')
            ->where('legacy_college', '!=', '')
            ->select('legacy_college', DB::raw('COUNT(*) as students'))
            ->groupBy('legacy_college')
            ->pluck('students', 'legacy_college');

        if ($unmapped->isNotEmpty()) {
            Log::warning('Student college values with no matching college; college_id left null.', $unmapped->all());
        }
    }

    public function down(): void
    {
        // Students assigned a college since the migration have no legacy text.
        DB::table('students')
            ->whereNotNull('college_id')
            ->update(['legacy_college' => DB::raw('(SELECT name FROM colleges WHERE colleges.id = students.college_id)')]);

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_enrolled_college_dept_idx');
            $table->dropConstrainedForeignId('college_id');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('legacy_college', 'college');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->index(['is_enrolled', 'college', 'department'], 'students_enrolled_college_dept_idx');
        });

        Schema::dropIfExists('colleges');
    }
};

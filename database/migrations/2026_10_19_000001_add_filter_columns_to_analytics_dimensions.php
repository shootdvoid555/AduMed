<?php

use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Columns for the id-based unit filter and for dynamic, normalized symptoms.
 * Only the analytics_* tables created by this feature change; no application
 * table is touched.
 *
 * - dim_affiliation gets college_id / department_id so filters match on the
 *   live ids, not the text name, and a renamed unit keeps working.
 * - dim_symptom gets normalized_name (matching key) and display_name (what the
 *   dashboard shows). A later nullable library_symptom_id can be added without
 *   changing how the dashboard reads these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(T::table(T::DIM_AFFILIATION), function (Blueprint $table) {
            $table->unsignedBigInteger('college_id')->nullable()->index('dim_affiliation_college_id_idx');
            $table->unsignedBigInteger('department_id')->nullable()->index('dim_affiliation_department_id_idx');
        });

        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->string('display_name')->nullable();
            $table->string('normalized_name')->nullable();
        });

        // Backfill rows created by the earlier fixed-list version.
        DB::table(T::table(T::DIM_SYMPTOM))->get(['symptom_key', 'name'])->each(function ($row) {
            DB::table(T::table(T::DIM_SYMPTOM))->where('symptom_key', $row->symptom_key)->update([
                'display_name' => $row->name,
                'normalized_name' => mb_strtolower(Str::squish($row->name)),
            ]);
        });

        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->unique('normalized_name', 'dim_symptom_normalized_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->dropUnique('dim_symptom_normalized_name_unique');
        });
        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->dropColumn(['display_name', 'normalized_name']);
        });

        Schema::table(T::table(T::DIM_AFFILIATION), function (Blueprint $table) {
            $table->dropIndex('dim_affiliation_college_id_idx');
            $table->dropIndex('dim_affiliation_department_id_idx');
        });
        Schema::table(T::table(T::DIM_AFFILIATION), function (Blueprint $table) {
            $table->dropColumn(['college_id', 'department_id']);
        });
    }
};

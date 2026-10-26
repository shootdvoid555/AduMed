<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets an imported masterlist headcount override the attack-rate denominator
 * for a department (employees) or college (students). population stays null
 * until someone imports a value; AnalyticsRefreshService::syncAffiliations()
 * only ever reads these when non-null and falls back to the live registered-
 * accounts count otherwise, so units with no masterlist value behave exactly
 * as they did before this migration.
 *
 * masterlist_aliases lets several source rows (e.g. five HRMDO sub-offices in
 * an HR export) roll up into one canonical department or college: unit_type
 * mirrors analytics_dim_affiliation's values ('office' for a department,
 * 'college' for a college), with exactly one of department_id/college_id set
 * depending on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->unsignedInteger('population')->nullable();
            $table->string('population_source')->nullable();
            $table->string('population_term')->nullable();
            $table->timestamp('population_updated_at')->nullable();
        });

        Schema::table('colleges', function (Blueprint $table) {
            $table->unsignedInteger('population')->nullable();
            $table->string('population_source')->nullable();
            $table->string('population_term')->nullable();
            $table->timestamp('population_updated_at')->nullable();
        });

        Schema::create('masterlist_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('alias_name');
            $table->string('unit_type');
            $table->foreignId('department_id')->nullable()->constrained('departments')->cascadeOnDelete();
            $table->foreignId('college_id')->nullable()->constrained('colleges')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['alias_name', 'unit_type'], 'masterlist_aliases_name_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masterlist_aliases');

        Schema::table('colleges', function (Blueprint $table) {
            $table->dropColumn(['population', 'population_source', 'population_term', 'population_updated_at']);
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn(['population', 'population_source', 'population_term', 'population_updated_at']);
        });
    }
};

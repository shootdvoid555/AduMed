<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff decisions on a tripped outbreak-detection rule (Confirm / Dismiss).
 *
 * Keyed by stable names (symptom_name, unit_type, unit_name, patient_type,
 * episode_start), never by analytics_dim_affiliation's numeric
 * affiliation_key: AnalyticsRefreshService::rebuild() deletes and recreates
 * that dimension table, so a key into it would silently lose every decision
 * on the next rebuild. This table is not part of the analytics star schema
 * and a rebuild never touches it.
 */
return new class extends Migration
{
    private const STATUS_CONSTRAINT = 'outbreak_reviews_status_allowed_check';

    public function up(): void
    {
        Schema::create('outbreak_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('symptom_name');
            $table->string('unit_type');
            $table->string('unit_name');
            $table->string('patient_type');
            $table->string('status');
            $table->date('episode_start');
            $table->date('episode_end')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('clinic_staff')->nullOnDelete();
            $table->timestamp('decided_at');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(
                ['symptom_name', 'unit_type', 'unit_name', 'patient_type', 'episode_start'],
                'outbreak_reviews_episode_unique',
            );
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE outbreak_reviews ADD CONSTRAINT '.self::STATUS_CONSTRAINT.
                " CHECK (status IN ('confirmed','dismissed'))",
            );
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE outbreak_reviews DROP CONSTRAINT IF EXISTS '.self::STATUS_CONSTRAINT);
        }

        Schema::dropIfExists('outbreak_reviews');
    }
};

<?php

use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the fields needed to distinguish "never reviewed for outbreak
 * eligibility" from "reviewed and found eligible" or "reviewed and
 * excluded" — today is_tracked alone can't tell those apart, since every
 * symptom defaults to tracked and nothing has ever set it otherwise.
 *
 * Additive only: no existing analytics_dim_symptom row's is_tracked value is
 * touched. reviewed_at is nullable with no backfill, so every existing row
 * (all symptoms discovered before this feature existed) becomes Unreviewed
 * while keeping its current is_tracked value and therefore its current
 * contribution to the live cluster table / epidemic curve unchanged.
 *
 * reviewed_by follows the same pattern already used for college_id /
 * department_id on this table (see 2026_10_19_000001_...): a plain nullable
 * id column, no formal foreign key, consistent with how this analytics
 * schema avoids hard constraints back into the live application tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(T::table(T::DIM_SYMPTOM), function (Blueprint $table) {
            $table->dropColumn(['reviewed_at', 'reviewed_by']);
        });
    }
};

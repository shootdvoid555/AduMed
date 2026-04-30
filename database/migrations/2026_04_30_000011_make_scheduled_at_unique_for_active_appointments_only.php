<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Drop the existing full unique index created earlier
        Schema::table('student_appointments', function (Blueprint $table) {
            // Use dropUnique with the column name to remove the previous constraint if it exists
            try {
                $table->dropUnique(['scheduled_at']);
            } catch (\Throwable $e) {
                // ignore if it doesn't exist
            }
        });

        // Create a partial unique index that only enforces uniqueness for non-cancelled appointments (Postgres)
        // This ensures cancelled appointments do not block the same timeslot from being rebooked.
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_scheduled_at_active_unique ON student_appointments (scheduled_at) WHERE status != 'cancelled'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop the partial index
        DB::statement("DROP INDEX IF EXISTS student_appointments_scheduled_at_active_unique");

        // Recreate the full unique index on scheduled_at
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->unique('scheduled_at');
        });
    }
};

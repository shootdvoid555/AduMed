<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Each odontogram save is now a dated visit, so a patient needs many dental_records rows.
     */
    public function up(): void
    {
        match (DB::getDriverName()) {
            'pgsql' => DB::statement('ALTER TABLE dental_records DROP CONSTRAINT IF EXISTS dental_records_student_number_unique'),
            'sqlite' => DB::statement('DROP INDEX IF EXISTS dental_records_student_number_unique'),
            default => null,
        };
    }

    /**
     * Not reversible: restoring the unique index fails once a patient has more than one chart.
     */
    public function down(): void
    {
        //
    }
};

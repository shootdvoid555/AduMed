<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Disable automatic transaction wrapping because the column may already exist.
     *
     * @var bool
     */
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // This migration is idempotent: if patient_id already exists on Supabase,
        // it will simply complete without error.
        // Only ensure the column is NOT NULL if it exists.
        if (Schema::hasColumn('patient_medical_infos', 'patient_id')) {
            DB::statement('ALTER TABLE patient_medical_infos ALTER COLUMN patient_id SET NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->dropColumn('patient_id');
        });
    }
};

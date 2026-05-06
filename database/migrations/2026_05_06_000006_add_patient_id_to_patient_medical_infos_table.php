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
        // patient_id has been replaced with student_number as the FK in create_patient_medical_infos_table
        // This migration is a no-op.
        return;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op migration; nothing to reverse.
        return;
    }
};

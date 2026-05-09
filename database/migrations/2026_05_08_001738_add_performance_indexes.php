<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Composite index for the most common outbreak dashboard query:
        // WHERE is_outbreak_case = true AND onset_date BETWEEN ...
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->index('student_number');
            $table->index(['is_outbreak_case', 'onset_date']);
        });

        Schema::table('dispensing_records', function (Blueprint $table) {
            $table->index('student_number');
        });

        // Composite index for availability lookups by date range + open status
        Schema::table('clinic_availabilities', function (Blueprint $table) {
            $table->index('staff_id');
            $table->index(['date', 'is_open']);
        });
    }

    public function down(): void
    {
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->dropIndex(['student_number']);
            $table->dropIndex(['is_outbreak_case', 'onset_date']);
        });

        Schema::table('dispensing_records', function (Blueprint $table) {
            $table->dropIndex(['student_number']);
        });

        Schema::table('clinic_availabilities', function (Blueprint $table) {
            $table->dropIndex(['staff_id']);
            $table->dropIndex(['date', 'is_open']);
        });
    }
};

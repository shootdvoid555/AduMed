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
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->string('full_name')->nullable()->after('student_id');
            $table->string('id_number')->nullable()->after('full_name');
            $table->string('appointment_type', 32)->nullable()->after('reason');
            $table->string('clinic_branch', 32)->nullable()->after('appointment_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropColumn(['full_name', 'id_number', 'appointment_type', 'clinic_branch']);
        });
    }
};

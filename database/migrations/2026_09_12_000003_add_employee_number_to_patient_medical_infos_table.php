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
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_number')->nullable()->after('student_number');
            $table->foreign('employee_number')->references('employee_number')->on('employees')->cascadeOnDelete();
        });

        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->unsignedInteger('student_number')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patient_medical_infos', function (Blueprint $table) {
            $table->dropForeign(['employee_number']);
            $table->dropColumn('employee_number');
            $table->unsignedInteger('student_number')->nullable(false)->change();
        });
    }
};

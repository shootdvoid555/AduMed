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
        Schema::create('patient_medical_infos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('student_number');
            $table->foreign('student_number')->references('student_number')->on('students')->cascadeOnDelete();
            $table->string('medical_condition')->nullable(); // e.g., fever, cough, gastrointestinal
            $table->text('symptoms')->nullable(); // Detailed symptoms description
            $table->date('onset_date')->nullable(); // When symptoms started
            $table->string('severity_level')->default('mild'); // mild, moderate, severe
            $table->boolean('is_outbreak_case')->default(false); // Flag for outbreak tracking
            $table->string('college')->nullable(); // College where the case occurred
            $table->string('department')->nullable(); // Department within college
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_medical_infos');
    }
};

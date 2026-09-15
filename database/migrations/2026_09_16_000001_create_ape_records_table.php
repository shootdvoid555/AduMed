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
        Schema::create('ape_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('student_number')->nullable();
            $table->unsignedInteger('employee_number')->nullable();
            $table->string('academic_year');
            $table->string('department')->nullable();
            $table->string('status')->default('pending');
            $table->text('remarks')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->foreignId('cleared_by')->nullable()->constrained('clinic_staff')->nullOnDelete();
            $table->timestamps();

            $table->foreign('student_number')->references('student_number')->on('students')->cascadeOnDelete();
            $table->foreign('employee_number')->references('employee_number')->on('employees')->cascadeOnDelete();
            $table->unique(['student_number', 'academic_year']);
            $table->unique(['employee_number', 'academic_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ape_records');
    }
};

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
        Schema::create('students', function (Blueprint $table) {
            $table->unsignedInteger('student_number')->primary();
            $table->string('last_name');
            $table->string('first_name');
            $table->string('middle_initial', 1)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('college')->nullable();
            $table->string('department')->nullable();
            $table->boolean('is_enrolled')->default(true);
            $table->boolean('is_scholar')->default(false);
            $table->string('scholar_type')->nullable();
            $table->boolean('is_student_assistant')->default(false);
            $table->string('student_assistant_department')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
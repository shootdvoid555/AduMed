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
        if (Schema::hasTable('student_appointments')) {
            return;
        }

        Schema::create('student_appointments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('student_number');
            $table->foreign('student_number')->references('student_number')->on('students')->cascadeOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('reason', 500)->nullable();
            $table->string('status', 32)->default('pending');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_appointments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispensing_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('student_number');
            $table->foreign('student_number')->references('student_number')->on('students')->onDelete('cascade');
            $table->foreignId('appointment_id')->nullable()->constrained('student_appointments')->onDelete('set null');
            $table->string('dispensed_by');
            $table->json('dispensed_items'); // [{id, name, quantity, unit}]
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispensing_records');
    }
};

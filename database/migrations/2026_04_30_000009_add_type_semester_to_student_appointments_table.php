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
            $table->string('type_semester', 16)->nullable()->after('appointment_type');
            $table->unique(['student_number', 'appointment_type', 'type_semester']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropUnique(['student_number', 'appointment_type', 'type_semester']);
            $table->dropColumn('type_semester');
        });
    }
};
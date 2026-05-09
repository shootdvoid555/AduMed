<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            try {
                $table->dropUnique(['student_number', 'appointment_type', 'type_semester']);
            } catch (\Throwable $e) {
                // ignore if already dropped
            }
        });

        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_type_semester_active_unique ON student_appointments (student_number, appointment_type, type_semester) WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')");
    }

    public function down(): void
    {
        DB::statement("DROP INDEX IF EXISTS student_appointments_type_semester_active_unique");

        Schema::table('student_appointments', function (Blueprint $table) {
            $table->unique(['student_number', 'appointment_type', 'type_semester']);
        });
    }
};

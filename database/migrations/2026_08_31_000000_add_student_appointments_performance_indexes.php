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
        // Postgres does not auto-index a foreign key's referencing column, and
        // student_number is filtered on nearly every student/clinic-staff page load.
        // (The existing student_number+appointment_type+type_semester unique index is
        // partial — it excludes cancelled/rejected/rescheduled rows — so it doesn't
        // reliably cover plain student_number lookups across all statuses.)
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->index('student_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropIndex(['student_number']);
        });
    }
};

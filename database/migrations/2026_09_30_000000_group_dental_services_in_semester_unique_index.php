<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Cleaning and Pasta share one semester allowance, and student_number/
     * employee_number are mutually exclusive per row, so the uniqueness
     * check has to be keyed on expressions, not raw columns: a CASE that
     * folds the two dental types together, and a COALESCE that resolves
     * to whichever patient identifier is actually set.
     */
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_type_semester_active_unique');

        DB::statement("
            CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_type_semester_active_unique
            ON student_appointments (
                (COALESCE('S:' || CAST(student_number AS TEXT), 'E:' || CAST(employee_number AS TEXT))),
                (CASE WHEN appointment_type IN ('Cleaning', 'Pasta') THEN 'dental' ELSE appointment_type END),
                type_semester
            )
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_type_semester_active_unique');

        DB::statement("
            CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_type_semester_active_unique
            ON student_appointments (student_number, appointment_type, type_semester)
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')
        ");
    }
};

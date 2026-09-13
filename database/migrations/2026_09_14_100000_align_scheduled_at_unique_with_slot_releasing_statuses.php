<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Line the slot index up with StudentAppointment::SLOT_RELEASING_STATUSES.
     *
     * The index only excluded 'cancelled', while the application has long
     * treated 'rejected' and 'rescheduled' as releasing the slot too. So
     * slotIsTaken() would report a slot free and the write that followed would
     * hit a 23505 against a rejected row parked on the same timestamp — which
     * is how accepting a reschedule offer turned into a 500.
     *
     * SLOT_RELEASING_STATUSES is the source of truth; keep this predicate
     * matching it.
     */
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_scheduled_at_active_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_scheduled_at_active_unique
            ON student_appointments (scheduled_at)
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')");

        // Restate the type/semester index with its predicate. It is already
        // correct on Postgres, but SQLite rebuilds the whole table on a column
        // change and puts its indexes back without the WHERE clause — which
        // left the test database stricter than production and able to hide
        // exactly this class of bug.
        DB::statement('DROP INDEX IF EXISTS student_appointments_type_semester_active_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_type_semester_active_unique
            ON student_appointments (student_number, appointment_type, type_semester)
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_scheduled_at_active_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_scheduled_at_active_unique
            ON student_appointments (scheduled_at)
            WHERE status != 'cancelled'");
    }
};

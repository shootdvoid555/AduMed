<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Make slot exclusivity per branch instead of global.
     *
     * The unique index on scheduled_at alone meant a booking at ST Clinic
     * blocked the same time at every other branch. Each branch serves its own
     * patients, so the slot is unique per (branch, time). clinic_branch is
     * nullable and NULLs never collide in a unique index, so legacy rows
     * without a branch are folded into one bucket with COALESCE.
     *
     * The predicate must keep matching StudentAppointment::SLOT_RELEASING_STATUSES.
     */
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_scheduled_at_active_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_scheduled_at_active_unique
            ON student_appointments (COALESCE(clinic_branch, ''), scheduled_at)
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS student_appointments_scheduled_at_active_unique');
        DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS student_appointments_scheduled_at_active_unique
            ON student_appointments (scheduled_at)
            WHERE status NOT IN ('cancelled', 'rejected', 'rescheduled')");
    }
};

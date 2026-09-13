<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turns "rescheduled" from a dead end into an offer the patient can answer.
 *
 * Until now rescheduling only set the status and a remark: scheduled_at kept
 * pointing at the old time, no new slot was ever named, and the patient had
 * nothing to respond to. These two columns carry the slot the clinic is
 * offering and the date that offer lapses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->timestamp('proposed_scheduled_at')->nullable()->after('scheduled_at');
            $table->timestamp('reschedule_offer_expires_at')->nullable()->after('proposed_scheduled_at');

            // An outstanding offer holds its slot, so every booking attempt and
            // every capacity count reads this column.
            $table->index('proposed_scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropIndex(['proposed_scheduled_at']);
            $table->dropColumn(['proposed_scheduled_at', 'reschedule_offer_expires_at']);
        });
    }
};

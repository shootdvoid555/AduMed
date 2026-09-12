<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Idempotency marker for the daily reminder job.
     *
     * A column rather than a cache key: the external cron pinger skews by up to
     * 20 minutes, so the reminder schedule runs hourly and must be able to tell
     * which appointments it has already covered. A column survives a cache
     * flush and doubles as the clinic's audit trail of what was sent when.
     */
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropColumn('reminder_sent_at');
        });
    }
};

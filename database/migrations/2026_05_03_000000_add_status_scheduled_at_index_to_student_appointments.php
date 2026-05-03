<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_appointments')) {
            return;
        }

        Schema::table('student_appointments', function (Blueprint $table) {
            $table->index(['status', 'scheduled_at'], 'student_appointments_status_scheduled_at_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('student_appointments')) {
            return;
        }

        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropIndex('student_appointments_status_scheduled_at_index');
        });
    }
};

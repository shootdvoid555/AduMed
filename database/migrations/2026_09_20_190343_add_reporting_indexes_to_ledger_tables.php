<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->index('occurred_on');
            $table->index('created_at');
        });

        Schema::table('dispensing_records', function (Blueprint $table) {
            $table->index('created_at');
        });

        // clinic_id already carries an index from its FK constraint (added
        // alongside dispensing_records/inventory_transactions), so only the
        // report-facing date columns need one here.
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->index('scheduled_at');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex(['occurred_on']);
            $table->dropIndex(['created_at']);
        });

        Schema::table('dispensing_records', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropIndex(['scheduled_at']);
            $table->dropIndex(['created_at']);
        });
    }
};

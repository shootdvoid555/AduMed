<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('completed_at')
                ->constrained('clinic_staff')->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->after('approved_by')
                ->constrained('clinic_staff')->nullOnDelete();
            $table->foreignId('rescheduled_by')->nullable()->after('rejected_by')
                ->constrained('clinic_staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropConstrainedForeignId('rescheduled_by');
        });
    }
};

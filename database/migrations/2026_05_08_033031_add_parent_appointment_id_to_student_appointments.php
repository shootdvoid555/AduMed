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
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_appointment_id')->nullable()->after('id');
            $table->foreign('parent_appointment_id')->references('id')->on('student_appointments')->nullOnDelete();
            $table->index('parent_appointment_id');
        });
    }

    public function down(): void
    {
        Schema::table('student_appointments', function (Blueprint $table) {
            $table->dropForeign(['parent_appointment_id']);
            $table->dropIndex(['parent_appointment_id']);
            $table->dropColumn('parent_appointment_id');
        });
    }
};

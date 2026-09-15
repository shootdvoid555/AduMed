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
        Schema::table('dispensing_records', function (Blueprint $table) {
            if (! Schema::hasColumn('dispensing_records', 'clinic_branch')) {
                $table->string('clinic_branch', 32)->nullable()->after('appointment_id');
            }
        });

        Schema::table('dental_records', function (Blueprint $table) {
            if (! Schema::hasColumn('dental_records', 'clinic_branch')) {
                $table->string('clinic_branch', 32)->nullable()->after('employee_number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dispensing_records', function (Blueprint $table) {
            if (Schema::hasColumn('dispensing_records', 'clinic_branch')) {
                $table->dropColumn('clinic_branch');
            }
        });

        Schema::table('dental_records', function (Blueprint $table) {
            if (Schema::hasColumn('dental_records', 'clinic_branch')) {
                $table->dropColumn('clinic_branch');
            }
        });
    }
};

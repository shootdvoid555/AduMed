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
        Schema::table('clinic_staff', function (Blueprint $table) {
            $table->string('clinic_branch', 32)->nullable()->after('position');
        });

        Schema::table('clinic_availabilities', function (Blueprint $table) {
            $table->string('clinic_branch', 32)->nullable()->after('staff_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clinic_staff', function (Blueprint $table) {
            $table->dropColumn('clinic_branch');
        });

        Schema::table('clinic_availabilities', function (Blueprint $table) {
            $table->dropColumn('clinic_branch');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One manually reported foot traffic counter per clinic branch. Staff bump
 * it up or down from the Overview dashboard; patients see it read-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_foot_traffic_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->unique()->constrained('clinics')->cascadeOnDelete();
            $table->unsignedInteger('current_count')->default(0);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_foot_traffic_counters');
    }
};

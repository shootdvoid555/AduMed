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
        Schema::create('clinic_staff_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_staff_id')->constrained('clinic_staff')->cascadeOnDelete();
            $table->string('permission_key', 64);
            $table->boolean('granted');
            $table->timestamps();

            $table->unique(['clinic_staff_id', 'permission_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clinic_staff_permissions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_availabilities', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->boolean('is_open')->default(true)->index();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_availabilities');
    }
};

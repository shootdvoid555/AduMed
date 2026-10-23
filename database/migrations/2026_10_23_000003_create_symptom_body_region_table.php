<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symptom_body_region', function (Blueprint $table) {
            $table->id();
            $table->foreignId('symptom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('body_region_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['symptom_id', 'body_region_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('symptom_body_region');
    }
};

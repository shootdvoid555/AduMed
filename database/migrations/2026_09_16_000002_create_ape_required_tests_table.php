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
        Schema::create('ape_required_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ape_record_id')->constrained('ape_records')->cascadeOnDelete();
            $table->string('test_type');
            $table->boolean('is_default')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('clinic_staff')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ape_record_id', 'test_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ape_required_tests');
    }
};

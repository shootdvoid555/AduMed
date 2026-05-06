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
        // college and department are now created directly in create_students_table
        // population_size has been removed entirely
        // This migration is a no-op.
        return;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op migration; nothing to reverse.
        return;
    }
};

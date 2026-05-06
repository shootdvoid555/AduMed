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
        // Name has been moved to individual fields (first_name, last_name, middle_initial) in create_students_table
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

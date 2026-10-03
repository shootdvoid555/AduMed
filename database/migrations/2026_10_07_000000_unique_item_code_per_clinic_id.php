<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique('inventory_items_code_branch_unique');
            $table->unique(['item_code', 'clinic_id'], 'inventory_items_code_clinic_unique');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropUnique('inventory_items_code_clinic_unique');
            $table->unique(['item_code', 'clinic_branch'], 'inventory_items_code_branch_unique');
        });
    }
};

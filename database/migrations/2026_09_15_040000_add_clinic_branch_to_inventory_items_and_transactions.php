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
        Schema::table('inventory_items', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_items', 'clinic_branch')) {
                // Nullable = shared/global stock visible to every branch; a tagged
                // item is only visible to staff in that branch (or global-access staff).
                $table->string('clinic_branch', 32)->nullable()->after('category');
            }
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_transactions', 'clinic_branch')) {
                $table->string('clinic_branch', 32)->nullable()->after('inventory_item_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_items', 'clinic_branch')) {
                $table->dropColumn('clinic_branch');
            }
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_transactions', 'clinic_branch')) {
                $table->dropColumn('clinic_branch');
            }
        });
    }
};

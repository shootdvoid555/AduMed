<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only. Nullable so no existing row needs a value here yet;
     * php artisan inventory:backfill-catalog fills it in as an explicit,
     * reviewable step, not a migration. restrictOnDelete (never cascade):
     * a catalog row must not be deletable while branch rows still point to
     * it.
     */
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_items', 'catalog_id')) {
                $table->foreignId('catalog_id')->nullable()->after('item_code')
                    ->constrained('inventory_catalog')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_items', 'catalog_id')) {
                $table->dropConstrainedForeignId('catalog_id');
            }
        });
    }
};

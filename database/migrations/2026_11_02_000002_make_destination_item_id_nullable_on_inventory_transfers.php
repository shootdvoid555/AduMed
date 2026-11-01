<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Loosening a NOT NULL constraint to nullable cannot lose data. This lets
     * a transfer be created before its destination branch row exists:
     * confirmTransfer() now finds-or-creates that row (matched by
     * catalog_id) at receive time and sets destination_item_id then, instead
     * of distributeStore() creating it eagerly by item_code at distribution
     * time.
     */
    public function up(): void
    {
        Schema::table('inventory_transfers', function (Blueprint $table) {
            $table->foreignId('destination_item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $nullCount = (int) DB::table('inventory_transfers')->whereNull('destination_item_id')->count();

        if ($nullCount > 0) {
            Log::warning("Skipped re-tightening inventory_transfers.destination_item_id to NOT NULL: {$nullCount} row(s) still have no destination item (expected while a transfer is in transit under the new flow).");

            return;
        }

        Schema::table('inventory_transfers', function (Blueprint $table) {
            $table->foreignId('destination_item_id')->nullable(false)->change();
        });
    }
};

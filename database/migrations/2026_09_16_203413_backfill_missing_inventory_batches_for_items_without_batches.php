<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The original 2026_09_15_000002 backfill only covered items that existed at
 * that moment. Items created afterward with a nonzero `quantity` but no
 * matching batch row (e.g. seeded directly, bypassing InventoryStockService)
 * are invisible to distribute(), which sums batches only — every dispense
 * against them fails with "Insufficient stock" no matter how high `quantity`
 * reads. This closes that gap for any item still missing a batch.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('inventory_items')
            ->where('quantity', '>', 0)
            ->whereNotIn('id', function ($query) {
                $query->select('inventory_item_id')->from('inventory_batches');
            })
            ->orderBy('id')
            ->get()
            ->each(function ($item) {
                DB::table('inventory_batches')->insert([
                    'inventory_item_id' => $item->id,
                    'batch_number' => null,
                    'expiry_date' => $item->expiry_date,
                    'quantity_received' => $item->quantity,
                    'quantity_remaining' => $item->quantity,
                    'supplier_name' => null,
                    'received_on' => $item->created_at ?? now()->toDateString(),
                    'inventory_transaction_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // Not reversible in isolation — batches inserted here are
        // indistinguishable from other batch-number-less, transaction-less
        // batches that may have been created for other reasons since.
    }
};

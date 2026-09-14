<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('inventory_items')->orderBy('id')->chunkById(100, function ($items) {
            foreach ($items as $item) {
                if ($item->quantity <= 0) {
                    continue;
                }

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
            }
        });
    }

    public function down(): void
    {
        DB::table('inventory_batches')
            ->whereNull('batch_number')
            ->whereNull('inventory_transaction_id')
            ->delete();
    }
};

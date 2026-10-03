<?php

namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use Illuminate\Validation\ValidationException;

class InventoryStockService
{
    /**
     * Draw down `quantity` units from an item's batches, earliest-expiry-first (FEFO),
     * splitting across batches when one alone isn't enough. Fails validation on the
     * quantity field if the item doesn't have enough stock across all its batches combined.
     *
     * @return array<int, array{batch_id:int, batch_number:?string, expiry_date:?string, quantity:int}>
     */
    public function distribute(InventoryItem $item, int $quantity): array
    {
        $item = InventoryItem::lockForUpdate()->findOrFail($item->id);

        $available = (int) $item->batches()->where('quantity_remaining', '>', 0)->sum('quantity_remaining');

        if ($available < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient stock for {$item->name}. Available: {$available}.",
            ]);
        }

        $remaining = $quantity;
        $breakdown = [];

        $batches = $item->batches()
            ->where('quantity_remaining', '>', 0)
            ->lockForUpdate()
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->orderBy('received_on')
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $draw = min($batch->quantity_remaining, $remaining);
            $batch->decrement('quantity_remaining', $draw);
            $remaining -= $draw;

            $breakdown[] = [
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expiry_date' => $batch->expiry_date?->toDateString(),
                'quantity' => $draw,
            ];
        }

        $this->recalculate($item);

        return $breakdown;
    }

    public function receive(InventoryItem $item, array $attrs): InventoryBatch
    {
        $item = InventoryItem::lockForUpdate()->findOrFail($item->id);

        $batch = $item->batches()->create([
            'batch_number' => $attrs['batch_number'] ?? null,
            'expiry_date' => $attrs['expiry_date'] ?? null,
            'quantity_received' => $attrs['quantity'],
            'quantity_remaining' => $attrs['quantity'],
            'supplier_name' => $attrs['supplier_name'] ?? null,
            'received_on' => $attrs['occurred_on'],
            'inventory_transaction_id' => $attrs['inventory_transaction_id'] ?? null,
        ]);

        $this->recalculate($item);

        return $batch;
    }

    public function recalculate(InventoryItem $item): void
    {
        $item->refresh();

        $totals = $item->batches()
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('SUM(quantity_remaining) as qty, MIN(expiry_date) as earliest_expiry')
            ->first();

        $item->update([
            'quantity' => (int) ($totals->qty ?? 0),
            'expiry_date' => $totals->earliest_expiry,
        ]);
    }
}

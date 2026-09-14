<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBatch extends Model
{
    protected $fillable = [
        'inventory_item_id',
        'batch_number',
        'expiry_date',
        'quantity_received',
        'quantity_remaining',
        'supplier_name',
        'received_on',
        'inventory_transaction_id',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'received_on' => 'date',
        ];
    }

    public function item()
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function transaction()
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
    }

    public function isExhausted(): bool
    {
        return $this->quantity_remaining <= 0;
    }
}

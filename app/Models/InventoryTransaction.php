<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    protected $fillable = [
        'inventory_item_id',
        'clinic_branch',
        'type',
        'quantity',
        'batch_number',
        'expiry_date',
        'supplier_name',
        'destination_clinic',
        'authorized_by',
        'occurred_on',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'occurred_on' => 'date',
        ];
    }

    public function item()
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function batch()
    {
        return $this->hasOne(InventoryBatch::class);
    }
}

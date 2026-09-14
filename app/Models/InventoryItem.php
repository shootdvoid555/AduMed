<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    protected $fillable = [
        'item_code',
        'name',
        'category',
        'unit',
        'quantity',
        'beginning_balance',
        'critical_threshold',
        'expiry_date',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
        ];
    }

    public function transactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function batches()
    {
        return $this->hasMany(InventoryBatch::class);
    }

    public function nearestExpiringBatch(): ?InventoryBatch
    {
        return $this->batches()
            ->where('quantity_remaining', '>', 0)
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->first();
    }

    public function statusLabel(): string
    {
        if ($this->quantity <= 0) {
            return 'out_of_stock';
        }

        if ($this->quantity <= $this->critical_threshold) {
            return 'critical';
        }

        if ($this->quantity <= $this->critical_threshold * 2) {
            return 'low_stock';
        }

        return 'in_stock';
    }
}

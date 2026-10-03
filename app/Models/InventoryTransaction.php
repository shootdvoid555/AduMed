<?php

namespace App\Models;

use App\Enums\InventoryTransactionType;
use App\Models\Scopes\ClinicScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransaction extends Model
{
    protected $fillable = [
        'inventory_item_id',
        'clinic_branch',
        'clinic_id',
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
            'type' => InventoryTransactionType::class,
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

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new ClinicScope);

        static::saving(function (InventoryTransaction $transaction) {
            if ($transaction->clinic_branch !== null) {
                $transaction->clinic_id = Clinic::idForBranch($transaction->clinic_branch);
            }
        });
    }
}

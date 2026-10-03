<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransfer extends Model
{
    public const PENDING = 'pending';
    public const RECEIVED = 'received';

    protected $fillable = [
        'source_item_id',
        'destination_item_id',
        'source_branch',
        'destination_branch',
        'quantity',
        'batch_breakdown',
        'authorized_by',
        'occurred_on',
        'status',
        'received_by',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'batch_breakdown' => 'array',
            'occurred_on' => 'date',
            'received_at' => 'datetime',
        ];
    }

    public function sourceItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'source_item_id');
    }

    public function destinationItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'destination_item_id');
    }
}

<?php

namespace App\Models;

use App\Models\Scopes\ClinicScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'item_code',
        'catalog_id',
        'name',
        'category',
        'clinic_branch',
        'clinic_id',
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

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(InventoryCatalog::class, 'catalog_id');
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new ClinicScope);

        static::saving(function (InventoryItem $item) {
            if ($item->clinic_branch !== null) {
                $item->clinic_id = Clinic::idForBranch($item->clinic_branch);
            }
        });
    }

    /**
     * Scope items to a branch, always including shared/global stock
     * (clinic_branch = null). Passing null is a no-op (global-access staff).
     */
    public function scopeForBranch(Builder $query, ?int $clinicId): Builder
    {
        if ($clinicId === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($clinicId) {
            $query->where('clinic_id', $clinicId)
                ->orWhereNull('clinic_id');
        });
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

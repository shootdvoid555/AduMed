<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCatalog extends Model
{
    protected $table = 'inventory_catalog';

    protected $fillable = [
        'name',
        'item_code',
        'category',
        'unit',
        'description',
        'match_key',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'catalog_id');
    }

    public static function matchKey(string $name, string $category, ?string $unit): string
    {
        $normalized = fn (string $value) => preg_replace('/\s+/', ' ', trim(strtolower($value)));

        return implode('|', [$normalized($name), $normalized($category), $normalized($unit ?? '')]);
    }
}

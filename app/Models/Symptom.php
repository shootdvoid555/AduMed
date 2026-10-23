<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Symptom extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'normalized_name',
        'is_systemic',
        'is_active',
    ];

    protected $casts = [
        'is_systemic' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function bodyRegions(): BelongsToMany
    {
        return $this->belongsToMany(BodyRegion::class, 'symptom_body_region');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Trims and collapses internal whitespace, lowercased, so "Sore  Throat"
     * and "sore throat" collide on the unique normalized_name column.
     */
    public static function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    }

    /**
     * Applicable to a region means explicitly linked to it, or systemic
     * (systemic symptoms are valid for any region, including none selected).
     */
    public function isApplicableToBodyRegion(?BodyRegion $bodyRegion): bool
    {
        if ($this->is_systemic) {
            return true;
        }

        if ($bodyRegion === null) {
            return false;
        }

        return $this->bodyRegions->contains('id', $bodyRegion->id);
    }
}

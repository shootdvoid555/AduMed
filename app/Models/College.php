<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The canonical colleges a student can belong to. Rows are deactivated rather
 * than deleted, so students keep their reference to a college that is retired.
 */
class College extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'is_active',
        'population',
        'population_source',
        'population_term',
        'population_updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'population_updated_at' => 'datetime',
        ];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}

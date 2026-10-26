<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The canonical departments an employee can belong to. Rows are deactivated
 * rather than deleted, so employees keep their reference to a department that
 * is retired.
 */
class Department extends Model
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

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}

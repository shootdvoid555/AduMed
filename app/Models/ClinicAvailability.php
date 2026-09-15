<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClinicAvailability extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'is_open',
        'slots',
        'staff_id',
        'clinic_branch',
        'reason',
    ];

    protected $casts = [
        'date' => 'date',
        'is_open' => 'boolean',
        'slots' => 'array',
    ];

    /**
     * Scope availability rows to a branch, always including global (branch-less)
     * calendar entries. Passing null is a no-op (global/privileged staff view).
     */
    public function scopeForBranch(Builder $query, ?string $branch): Builder
    {
        if ($branch === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($branch) {
            $query->where('clinic_branch', $branch)
                ->orWhereNull('clinic_branch');
        });
    }
}

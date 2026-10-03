<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicStaff extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'employee_id',
        'role',
        'clinic_branch',
        'clinic_id',
        'is_active',
        'last_seen_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Get the user that the clinic staff belongs to.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(ClinicStaffPermission::class);
    }

    protected static function booted(): void
    {
        static::saving(function (ClinicStaff $staff) {
            $staff->clinic_id = Clinic::idForBranch($staff->clinic_branch);
        });
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * Determine whether this staff member has global (all-branch) access.
     */
    public function isGlobal(): bool
    {
        return $this->clinic_branch === null;
    }

    /**
     * Scope staff to a given branch, always including global (branch-less) staff.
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

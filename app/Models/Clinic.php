<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Clinic extends Model
{
    public const SERVICES = ['Cleaning', 'Pasta', 'General'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'is_active',
        'accepts_appointments',
        'services',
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
            'accepts_appointments' => 'boolean',
            'services' => 'array',
        ];
    }

    /**
     * Resolve a stored branch label ("ST" or "ST Clinic") to its clinics.id.
     */
    public static function idForBranch(?string $branch): ?int
    {
        if ($branch === null || $branch === '') {
            return null;
        }

        $name = str_ends_with($branch, ' Clinic') ? $branch : $branch.' Clinic';

        return static::where('name', $name)->value('id');
    }

    /**
     * The branch nurses may receive fresh stock into and whose nurses may
     * act on its own-branch supply rules. Configurable via the
     * main_clinic_id system setting (System Settings, super admin only);
     * falls back to "ST Clinic" by name until that setting is set, so
     * nothing changes for anyone until an owner explicitly configures it.
     */
    public static function mainBranchId(): ?int
    {
        $configured = Setting::get('main_clinic_id');

        if ($configured !== null) {
            return (int) $configured;
        }

        return static::where('name', 'ST Clinic')->value('id');
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function clinicStaff(): HasMany
    {
        return $this->hasMany(ClinicStaff::class);
    }

    public function trafficStatus(): HasOne
    {
        return $this->hasOne(ClinicTrafficStatus::class);
    }
}

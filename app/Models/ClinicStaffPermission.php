<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicStaffPermission extends Model
{
    protected $fillable = [
        'clinic_staff_id',
        'permission_key',
        'granted',
    ];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
        ];
    }

    public function clinicStaff(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class);
    }
}

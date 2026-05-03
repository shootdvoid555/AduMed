<?php

namespace App\Models;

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
        'reason',
    ];

    protected $casts = [
        'date' => 'date',
        'is_open' => 'boolean',
        'slots' => 'array',
    ];
}

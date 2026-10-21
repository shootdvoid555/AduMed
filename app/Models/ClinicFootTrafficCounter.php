<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicFootTrafficCounter extends Model
{
    public const LEVEL_LOW = 'low';

    public const LEVEL_MODERATE = 'moderate';

    public const LEVEL_HIGH = 'high';

    /**
     * Provisional traffic-level boundaries, not confirmed branch capacity
     * limits: 0-5 low, 6-15 moderate, 16+ high.
     */
    public const THRESHOLD_MODERATE = 6;

    public const THRESHOLD_HIGH = 16;

    protected $fillable = [
        'clinic_id',
        'current_count',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'current_count' => 'integer',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function levelFor(int $count): string
    {
        return match (true) {
            $count >= self::THRESHOLD_HIGH => self::LEVEL_HIGH,
            $count >= self::THRESHOLD_MODERATE => self::LEVEL_MODERATE,
            default => self::LEVEL_LOW,
        };
    }
}

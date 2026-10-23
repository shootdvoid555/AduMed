<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicTrafficStatus extends Model
{
    public const STATUS_LOW = 'low';

    public const STATUS_MODERATE = 'moderate';

    public const STATUS_SLIGHTLY_CROWDED = 'slightly_crowded';

    public const STATUS_OVERCROWDED = 'overcrowded';

    public const STATUSES = [
        self::STATUS_LOW,
        self::STATUS_MODERATE,
        self::STATUS_SLIGHTLY_CROWDED,
        self::STATUS_OVERCROWDED,
    ];

    /** Human-readable label per status, shared by the staff and patient UI. */
    public const LABELS = [
        self::STATUS_LOW => 'Low Traffic',
        self::STATUS_MODERATE => 'Moderate Traffic',
        self::STATUS_SLIGHTLY_CROWDED => 'Slightly Crowded',
        self::STATUS_OVERCROWDED => 'Overcrowded',
    ];

    protected $fillable = [
        'clinic_id',
        'status',
        'updated_by_user_id',
    ];

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function labelFor(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }
}

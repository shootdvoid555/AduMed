<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff decision (confirmed or dismissed) on one episode of a tripped
 * outbreak-detection rule. See the creating migration for why this is keyed
 * by stable names instead of analytics_dim_affiliation's affiliation_key.
 */
class OutbreakReview extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DISMISSED = 'dismissed';

    protected $fillable = [
        'symptom_name',
        'unit_type',
        'unit_name',
        'patient_type',
        'status',
        'episode_start',
        'episode_end',
        'decided_by',
        'decided_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'episode_start' => 'date',
            'episode_end' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'decided_by');
    }

    /** The stable key a cluster row is matched against. */
    public static function keyFor(string $symptomName, string $unitType, string $unitName, string $patientType, string $episodeStart): string
    {
        return mb_strtolower($symptomName).'|'.$unitType.'|'.mb_strtolower($unitName).'|'.$patientType.'|'.$episodeStart;
    }
}

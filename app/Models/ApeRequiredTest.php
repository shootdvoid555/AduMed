<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ApeRequiredTest extends Model
{
    public const COMPLETE_BLOOD_COUNT = 'complete_blood_count';

    public const CHEST_XRAY = 'chest_xray';

    public const FECALYSIS = 'fecalysis';

    public const URINALYSIS = 'urinalysis';

    public const CT_SCAN = 'ct_scan';

    public const TEST_TYPES = [
        self::COMPLETE_BLOOD_COUNT,
        self::CHEST_XRAY,
        self::FECALYSIS,
        self::URINALYSIS,
        self::CT_SCAN,
    ];

    public const TEST_LABELS = [
        self::COMPLETE_BLOOD_COUNT => 'Complete Blood Count',
        self::CHEST_XRAY => 'Chest X-ray',
        self::FECALYSIS => 'Fecalysis',
        self::URINALYSIS => 'Urinalysis',
        self::CT_SCAN => 'CT Scan',
    ];

    /** Baseline tests seeded automatically for an employee's APE record. CT Scan is always add-on-only. */
    public const DEFAULT_TEST_TYPES_EMPLOYEE = [
        self::COMPLETE_BLOOD_COUNT,
        self::CHEST_XRAY,
        self::URINALYSIS,
        self::FECALYSIS,
    ];

    /** Baseline tests seeded automatically for a student assistant's APE record. */
    public const DEFAULT_TEST_TYPES_STUDENT_ASSISTANT = [
        self::COMPLETE_BLOOD_COUNT,
        self::CHEST_XRAY,
    ];

    protected $fillable = [
        'ape_record_id',
        'test_type',
        'is_default',
        'added_by',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ApeRecord::class, 'ape_record_id');
    }

    public function document(): HasOne
    {
        return $this->hasOne(ApeDocument::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'added_by');
    }

    public function label(): string
    {
        return self::TEST_LABELS[$this->test_type] ?? $this->test_type;
    }
}

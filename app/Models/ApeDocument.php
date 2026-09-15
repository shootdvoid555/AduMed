<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApeDocument extends Model
{
    protected $fillable = [
        'ape_required_test_id',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'uploaded_by_type',
        'uploaded_by_id',
        'uploaded_at',
        'reviewed_at',
        'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function requiredTest(): BelongsTo
    {
        return $this->belongsTo(ApeRequiredTest::class, 'ape_required_test_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'reviewed_by');
    }

    public function isReviewed(): bool
    {
        return $this->reviewed_at !== null;
    }
}

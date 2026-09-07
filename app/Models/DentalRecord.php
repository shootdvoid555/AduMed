<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DentalRecord extends Model
{
    protected $fillable = [
        'student_number',
        'chart',
        'submitted_by',
    ];

    protected function casts(): array
    {
        return [
            'chart' => 'array',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }
}

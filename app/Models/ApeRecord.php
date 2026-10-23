<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApeRecord extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_INCOMPLETE = 'incomplete';

    public const STATUS_CLEARED = 'cleared';

    protected $fillable = [
        'student_number',
        'employee_number',
        'academic_year',
        'department',
        'status',
        'remarks',
        'cleared_at',
        'cleared_by',
    ];

    protected function casts(): array
    {
        return [
            'cleared_at' => 'datetime',
            'remarks' => 'encrypted',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_number', 'employee_number');
    }

    public function patient(): Student|Employee|null
    {
        return $this->student ?? $this->employee;
    }

    public function requiredTests(): HasMany
    {
        return $this->hasMany(ApeRequiredTest::class);
    }

    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'cleared_by');
    }

    public function scopeForAcademicYear($query, string $academicYear)
    {
        return $query->where('academic_year', $academicYear);
    }

    /**
     * A record can only be cleared once every required test has a document
     * and that document has been reviewed by a physician/director — an
     * upload alone is not enough.
     */
    public function canBeCleared(): bool
    {
        $tests = $this->relationLoaded('requiredTests')
            ? $this->requiredTests
            : $this->requiredTests()->with('document')->get();

        if ($tests->isEmpty()) {
            return false;
        }

        return $tests->every(fn (ApeRequiredTest $test) => $test->document !== null && $test->document->isReviewed());
    }
}

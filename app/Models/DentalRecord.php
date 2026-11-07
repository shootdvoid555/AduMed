<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DentalRecord extends Model
{
    protected $fillable = [
        'student_number',
        'employee_number',
        'clinic_branch',
        'chart',
        'remarks',
        'submitted_by',
    ];

    protected function casts(): array
    {
        return [
            'chart' => 'encrypted:array',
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
}

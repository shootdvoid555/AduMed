<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientMedicalInfo extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'student_number',
        'employee_number',
        'medical_condition',
        'symptoms',
        'onset_date',
        'severity_level',
        'is_outbreak_case',
        'college',
        'department',
        'program',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'onset_date' => 'date',
            'is_outbreak_case' => 'boolean',
            'symptoms' => 'encrypted',
        ];
    }

    /**
     * Get the student that owns this medical info.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }

    /**
     * Get the employee that owns this medical info (mutually exclusive with student()).
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_number', 'employee_number');
    }

    public function patient(): Student|Employee|null
    {
        return $this->student ?? $this->employee;
    }
}

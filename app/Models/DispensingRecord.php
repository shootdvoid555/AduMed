<?php

namespace App\Models;

use App\Models\Scopes\ClinicScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispensingRecord extends Model
{
    protected $fillable = [
        'student_number',
        'employee_number',
        'appointment_id',
        'clinic_branch',
        'clinic_id',
        'dispensed_by',
        'dispensed_items',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'dispensed_items' => 'encrypted:array',
            'notes' => 'encrypted',
        ];
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_number', 'employee_number');
    }

    public function patient(): Student|Employee|null
    {
        return $this->student ?? $this->employee;
    }

    public function appointment()
    {
        return $this->belongsTo(StudentAppointment::class, 'appointment_id');
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new ClinicScope);
    }
}

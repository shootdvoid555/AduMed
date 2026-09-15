<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DispensingRecord extends Model
{
    protected $fillable = [
        'student_number',
        'employee_number',
        'appointment_id',
        'clinic_branch',
        'dispensed_by',
        'dispensed_items',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'dispensed_items' => 'array',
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

    public function appointment()
    {
        return $this->belongsTo(StudentAppointment::class, 'appointment_id');
    }
}

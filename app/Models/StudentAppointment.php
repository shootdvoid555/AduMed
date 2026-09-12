<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudentAppointment extends Model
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
        'parent_appointment_id',
        'full_name',
        'id_number',
        'scheduled_at',
        'appointment_date',
        'reason',
        'chief_complaint',
        'additional_notes',
        'appointment_type',
        'clinic_branch',
        'type_semester',
        'status',
        'reminder_sent_at',
        'rejection_note',
        'consultation_vitals',
        'consultation_symptoms',
        'follow_up_plan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'appointment_date' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'consultation_vitals' => 'array',
            'consultation_symptoms' => 'array',
            'follow_up_plan' => 'array',
        ];
    }

    /**
     * The patient this appointment belongs to, whichever kind they are.
     *
     * student_number and employee_number are mutually exclusive, and code that
     * reached only for ->student silently skipped every employee-booked
     * appointment. Call this instead of either relation.
     */
    public function patient(): Student|Employee|null
    {
        return $this->student ?? $this->employee;
    }

    /**
     * Get the student that owns this appointment.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }

    /**
     * Get the employee that owns this appointment (mutually exclusive with student()).
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_number', 'employee_number');
    }

    public function dispensingRecord(): HasOne
    {
        return $this->hasOne(DispensingRecord::class, 'appointment_id');
    }

    public function followUpVisits(): HasMany
    {
        return $this->hasMany(self::class, 'parent_appointment_id');
    }

    public function parentAppointment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_appointment_id');
    }
}

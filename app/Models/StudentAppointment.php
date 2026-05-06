<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
            'consultation_vitals' => 'array',
            'consultation_symptoms' => 'array',
            'follow_up_plan' => 'array',
        ];
    }

    /**
     * Get the student that owns this appointment.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_number', 'student_number');
    }
}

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
        'student_id',
        'full_name',
        'id_number',
        'scheduled_at',
        'reason',
        'appointment_type',
        'clinic_branch',
        'type_semester',
        'status',
        'rejection_note',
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
        ];
    }

    /**
     * Get the student that owns this appointment.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

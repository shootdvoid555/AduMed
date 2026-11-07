<?php

namespace App\Models;

use App\Casts\EmailCast;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Student extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'student_number';

    /**
     * Indicates if the model's ID is incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The "type" of the primary key ID.
     *
     * @var string
     */
    protected $keyType = 'int';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'student_number',
        'first_name',
        'last_name',
        'suffix',
        'middle_initial',
        'email',
        'email_opt_out',
        'password',
        'college_id',
        'department',
        'program',
        'program_id',
        'birthdate',
        'must_change_password',
        'password_change_required',
        'is_enrolled',
        'is_active',
        'is_scholar',
        'scholar_type',
        'is_athlete',
        'sport',
        'is_student_assistant',
        'student_assistant_department',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'email_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email' => EmailCast::class,
            'email_opt_out' => 'boolean',
            'birthdate' => 'date',
            'must_change_password' => 'boolean',
            'password_change_required' => 'boolean',
            'is_enrolled' => 'boolean',
            'is_active' => 'boolean',
            'is_scholar' => 'boolean',
            'is_student_assistant' => 'boolean',
            'is_athlete' => 'boolean',
        ];
    }

    /**
     * Computed age from birthdate. Null until the student has supplied a
     * birthdate themselves (never collected during staff-side registration).
     */
    public function getAgeAttribute(): ?int
    {
        return $this->birthdate?->age;
    }

    /**
     * Computed accessor for full name (first_name middle_initial last_name).
     * Allows existing code using $student->name to continue working.
     */
    public function getNameAttribute(): string
    {
        $parts = [$this->first_name];
        if ($this->middle_initial) {
            $parts[] = $this->middle_initial.'.';
        }
        $parts[] = $this->last_name;
        if ($this->suffix) {
            $parts[] = $this->suffix;
        }

        return implode(' ', $parts);
    }

    /**
     * Get the student's college (null until one is assigned).
     */
    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    /**
     * The official program (null for a legacy value that matched none).
     */
    public function programRef(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    /**
     * Get the appointments for the student.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(StudentAppointment::class, 'student_number', 'student_number');
    }

    /**
     * Get the medical information for the student.
     */
    public function medicalInfo(): HasMany
    {
        return $this->hasMany(PatientMedicalInfo::class, 'student_number', 'student_number');
    }

    /**
     * Get the dental record for the student.
     */
    public function dentalRecord(): HasOne
    {
        return $this->hasOne(DentalRecord::class, 'student_number', 'student_number');
    }
}

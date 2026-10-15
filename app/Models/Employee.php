<?php

namespace App\Models;

use App\Casts\EmailCast;
use App\Casts\EncryptedPhoneCast;
use App\Models\Concerns\RoutesSmsNotifications;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Employee extends Authenticatable
{
    use HasFactory, Notifiable, RoutesSmsNotifications;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'employee_number';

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
        'employee_number',
        'first_name',
        'last_name',
        'suffix',
        'middle_initial',
        'email',
        'phone',
        'sms_opt_out',
        'email_opt_out',
        'password',
        'department_id',
        'birthdate',
        'must_change_password',
        'is_active',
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
            'phone' => EncryptedPhoneCast::class,
            'sms_opt_out' => 'boolean',
            'email_opt_out' => 'boolean',
            'birthdate' => 'date',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Computed accessor for full name (first_name middle_initial last_name).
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
     * Computed age from birthdate. Null until the employee has supplied a
     * birthdate themselves (never collected during staff-side registration).
     */
    public function getAgeAttribute(): ?int
    {
        return $this->birthdate?->age;
    }

    /**
     * Get the employee's department (null until one is assigned).
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Get the appointments for the employee.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(StudentAppointment::class, 'employee_number', 'employee_number');
    }

    /**
     * Get the medical information for the employee.
     */
    public function medicalInfo(): HasMany
    {
        return $this->hasMany(PatientMedicalInfo::class, 'employee_number', 'employee_number');
    }

    /**
     * Get the dental record for the employee.
     */
    public function dentalRecord(): HasOne
    {
        return $this->hasOne(DentalRecord::class, 'employee_number', 'employee_number');
    }
}

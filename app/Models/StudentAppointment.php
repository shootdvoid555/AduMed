<?php

namespace App\Models;

use App\Support\Reports\ReportRange;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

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
        'proposed_scheduled_at',
        'reschedule_offer_expires_at',
        'appointment_date',
        'reason',
        'chief_complaint',
        'additional_notes',
        'appointment_type',
        'source',
        'consultation_type',
        'clinic_branch',
        'clinic_id',
        'type_semester',
        'status',
        'completed_by',
        'completed_at',
        'approved_by',
        'rejected_by',
        'rescheduled_by',
        'reminder_sent_at',
        'rejection_note',
        'consultation_vitals',
        'consultation_symptoms',
        'follow_up_plan',
    ];

    public const SOURCE_ONLINE = 'online';

    public const SOURCE_WALK_IN = 'walk_in';

    public const STATUS_MISSED = 'missed';

    /**
     * Lock and return an approved appointment that the given provider workflow may complete.
     *
     * Returns the row already completed (status 'completed') so callers can treat a retry
     * as idempotent; aborts 422 if it does not match the patient, branch or provider types.
     * Must be called inside a transaction.
     *
     * @param  list<string>  $types
     */
    public static function lockForCompletion(int $id, string $patientNumber, ?string $branch, array $types): self
    {
        $appointment = static::query()->lockForUpdate()->findOrFail($id);

        $owner = (string) ($appointment->student_number ?? $appointment->employee_number);

        if ($owner !== $patientNumber
            || ($branch !== null && $appointment->clinic_branch !== $branch)
            || ! in_array($appointment->appointment_type, $types, true)) {
            abort(422, 'This appointment does not match the selected patient.');
        }

        if (! in_array($appointment->status, ['approved', 'completed'], true)) {
            abort(422, 'This appointment is not approved.');
        }

        return $appointment;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'proposed_scheduled_at' => 'datetime',
            'reschedule_offer_expires_at' => 'datetime',
            'appointment_date' => 'datetime',
            'completed_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'reason' => 'encrypted',
            'chief_complaint' => 'encrypted',
            'additional_notes' => 'encrypted',
            'rejection_note' => 'encrypted',
            'consultation_vitals' => 'encrypted:array',
            'consultation_symptoms' => 'encrypted:array',
            'follow_up_plan' => 'encrypted:array',
        ];
    }

    /**
     * The patient this appointment belongs to, whichever kind they are.
     *
     * student_number and employee_number are mutually exclusive, and code that
     * reached only for ->student silently skipped every employee-booked
     * appointment. Call this instead of either relation.
     */
    protected static function booted(): void
    {
        static::saving(function (StudentAppointment $appointment) {
            if ($appointment->clinic_branch !== null) {
                $appointment->clinic_id = Clinic::idForBranch($appointment->clinic_branch);
            }
        });
    }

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

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'completed_by')->withTrashed();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'approved_by')->withTrashed();
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'rejected_by')->withTrashed();
    }

    public function rescheduledBy(): BelongsTo
    {
        return $this->belongsTo(ClinicStaff::class, 'rescheduled_by')->withTrashed();
    }

    /**
     * Flip to completed and record who did it. Replaces every raw
     * ->update(['status' => 'completed']) so completed_by/completed_at and
     * the audit trail stay consistent across every completion path.
     */
    public function markCompleted(?ClinicStaff $by = null): void
    {
        $old = $this->status;

        $this->forceFill([
            'status' => 'completed',
            'completed_by' => $by?->id,
            'completed_at' => now(),
        ])->save();

        \App\Services\Audit\Audit::record(
            \App\Models\AuditLog::APPOINTMENT_COMPLETED,
            $this,
            ['status' => [$old, 'completed']],
        );
    }

    public function followUpVisits(): HasMany
    {
        return $this->hasMany(self::class, 'parent_appointment_id');
    }

    public function parentAppointment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_appointment_id');
    }

    /**
     * Statuses that no longer hold the slot named by scheduled_at.
     *
     * 'rescheduled' belongs here: once the clinic has offered a different
     * slot, the original time is free for somebody else, and the offered one
     * is held through proposed_scheduled_at instead.
     */
    public const SLOT_RELEASING_STATUSES = ['cancelled', 'rejected', 'rescheduled'];

    /**
     * Appointment types that share a single "one per semester" allowance.
     */
    public const DENTAL_SERVICE_TYPES = ['Cleaning', 'Pasta'];

    /**
     * Appointment types a physician sees and handles.
     */
    public const PHYSICIAN_SERVICE_TYPES = ['General'];

    /**
     * Moves the provider status endpoint may make, keyed by current status.
     * Anything slot-releasing is absent on purpose: bringing a cancelled,
     * rejected or rescheduled row back would reclaim a slot without the
     * booking checks. 'missed' is terminal: the scheduler sets it 30 minutes
     * after the slot, and a late patient is recorded as a walk-in instead.
     */
    public const STATUS_TRANSITIONS = [
        'approved' => ['completed', 'missed'],
    ];

    /**
     * Statuses a patient may still cancel from.
     */
    public const CANCELLABLE_STATUSES = ['pending', 'approved', 'rescheduled'];

    /**
     * Appointment types handled by a provider specialty ('physician' or 'dentist').
     *
     * @return list<string>
     */
    public static function typesForSpecialty(string $specialty): array
    {
        return $specialty === 'physician' ? self::PHYSICIAN_SERVICE_TYPES : self::DENTAL_SERVICE_TYPES;
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::STATUS_TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Appointments whose date falls in the range. The table has three date columns
     * (scheduled_at, appointment_date, created_at). Cancelled rows may have no slot
     * time, so fall back in that order. Use the same order in reportDate().
     */
    public function scopeInReportRange(Builder $query, ReportRange $range): Builder
    {
        $between = [$range->start, $range->end];

        return $query->where(function (Builder $q) use ($between) {
            $q->whereBetween('scheduled_at', $between)
                ->orWhere(fn (Builder $n) => $n->whereNull('scheduled_at')->whereBetween('appointment_date', $between))
                ->orWhere(fn (Builder $n) => $n->whereNull('scheduled_at')->whereNull('appointment_date')->whereBetween('created_at', $between));
        });
    }

    public function reportDate(): CarbonInterface
    {
        return $this->scheduled_at ?? $this->appointment_date ?? $this->created_at;
    }

    /**
     * Report bucket: completed | cancelled | missed | rejected | other.
     * An approved appointment 30+ minutes past its time counts as missed even if
     * the 5 minute scheduler has not flagged it yet.
     */
    public static function reportBucket(self $a): string
    {
        if ($a->status === 'approved' && $a->scheduled_at && $a->scheduled_at->lte(now()->subMinutes(30))) {
            return self::STATUS_MISSED;
        }

        return in_array($a->status, ['completed', 'cancelled', self::STATUS_MISSED, 'rejected'], true) ? $a->status : 'other';
    }

    /**
     * A reschedule offer the patient can still answer.
     */
    public function scopeWithOutstandingOffer(Builder $query): Builder
    {
        return $query->where('status', 'rescheduled')
            ->whereNotNull('proposed_scheduled_at')
            ->where(fn (Builder $q) => $q
                ->whereNull('reschedule_offer_expires_at')
                ->orWhere('reschedule_offer_expires_at', '>', now()));
    }

    public function hasOutstandingOffer(): bool
    {
        return $this->status === 'rescheduled'
            && $this->proposed_scheduled_at !== null
            && ($this->reschedule_offer_expires_at === null || $this->reschedule_offer_expires_at->isFuture());
    }

    /**
     * Every appointment currently occupying $when, whether by being booked
     * into it or by holding it as an open reschedule offer.
     *
     * Slots are exclusive per branch: each branch serves its own patients, so
     * 11:00 taken at ST Clinic says nothing about 11:00 elsewhere. A null
     * $branch means "any branch".
     *
     * This is the single definition of "taken" that booking validation, the
     * staff capacity counts and the accept endpoint all have to agree on.
     */
    public static function occupying(Carbon|string $when, ?string $branch = null, ?int $ignoreId = null): Builder
    {
        $at = $when instanceof Carbon ? $when : Carbon::parse($when);

        return static::query()
            ->when($branch !== null, fn (Builder $q) => $q->where('clinic_branch', $branch))
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $booked) => $booked
                    ->where('scheduled_at', $at)
                    ->whereNotIn('status', self::SLOT_RELEASING_STATUSES))
                ->orWhere(fn (Builder $held) => $held
                    ->where('proposed_scheduled_at', $at)
                    ->withOutstandingOffer()));
    }

    /**
     * Whether $patient already holds the most pending General appointments
     * one patient may (config clinic.max_pending_general_appointments).
     * Only their own rows still in 'pending' count.
     */
    public static function pendingGeneralLimitReached(Student|Employee $patient): bool
    {
        return $patient->appointments()
            ->where('appointment_type', 'General')
            ->where('status', 'pending')
            ->count() >= config('clinic.max_pending_general_appointments');
    }

    public static function slotIsTaken(Carbon|string $when, ?string $branch = null, ?int $ignoreId = null): bool
    {
        return static::occupying($when, $branch, $ignoreId)->exists();
    }

    /**
     * Another live appointment of this one's type and semester, for the same
     * patient.
     *
     * A patient may only hold one, and the database enforces it with a partial
     * unique index over (student_number, appointment_type, type_semester)
     * excluding SLOT_RELEASING_STATUSES. Anything that moves a row back into
     * that set — accepting a reschedule offer, most of all — has to ask this
     * first, or the index answers with a 500.
     */
    public function hasConflictingActiveAppointment(): bool
    {
        if ($this->appointment_type === null || $this->type_semester === null) {
            return false;
        }

        $column = $this->student_number !== null ? 'student_number' : 'employee_number';
        $identifier = $this->{$column};

        if ($identifier === null) {
            return false;
        }

        // Cleaning and Pasta share one semester allowance, so a conflict on
        // either type counts against both. Other types keep an exact match.
        $types = in_array($this->appointment_type, self::DENTAL_SERVICE_TYPES, true)
            ? self::DENTAL_SERVICE_TYPES
            : [$this->appointment_type];

        return static::query()
            ->whereKeyNot($this->getKey())
            ->where($column, $identifier)
            ->whereIn('appointment_type', $types)
            ->where('type_semester', $this->type_semester)
            ->whereNotIn('status', self::SLOT_RELEASING_STATUSES)
            ->exists();
    }

    /**
     * Every moment inside the window that is spoken for, as 'Y-m-d H:i:s'.
     *
     * Scoped to $branch, since a slot is only spoken for within its own branch.
     *
     * The list the patient's booking calendar greys out, and it has to mean
     * the same thing as occupying(): a rejected or rescheduled slot is free
     * and must not be greyed out, while a slot held by a live reschedule
     * offer must be, or the patient picks it and is refused at validation.
     *
     * @return Collection<int, string>
     */
    public static function occupiedTimesBetween(Carbon $start, Carbon $end, ?string $branch = null): Collection
    {
        $booked = static::query()
            ->when($branch !== null, fn (Builder $q) => $q->where('clinic_branch', $branch))
            ->whereNotIn('status', self::SLOT_RELEASING_STATUSES)
            ->whereBetween('scheduled_at', [$start, $end])
            ->pluck('scheduled_at');

        $held = static::query()
            ->when($branch !== null, fn (Builder $q) => $q->where('clinic_branch', $branch))
            ->withOutstandingOffer()
            ->whereBetween('proposed_scheduled_at', [$start, $end])
            ->pluck('proposed_scheduled_at');

        return $booked
            ->concat($held)
            ->filter()
            ->map(fn (Carbon $at): string => $at->format('Y-m-d H:i:s'))
            ->unique()
            ->sort()
            ->values();
    }
}

<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClinicAvailability extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'is_open',
        'slots',
        'staff_id',
        'clinic_branch',
        'reason',
    ];

    protected $casts = [
        'date' => 'date',
        'is_open' => 'boolean',
        'slots' => 'array',
    ];

    /**
     * Scope availability rows to a branch, always including global (branch-less)
     * calendar entries. Passing null is a no-op (global/privileged staff view).
     */
    /**
     * Whether a patient may book $at at $branch: a weekday, on one of the
     * configured slot times, on a day the clinic opened with that slot open.
     *
     * Mirrors what the availability API shows the booking page. A branch's own
     * row for the day wins over a branch-less (global) one, so a branch that
     * closed a day stays closed even if a global entry opened it.
     */
    public static function isSlotBookable(CarbonInterface $at, string $branch): bool
    {
        $time = $at->format('H:i');

        if ($at->second !== 0 || $at->isWeekend() || ! in_array($time, config('clinic.slots'), true)) {
            return false;
        }

        $availability = static::query()
            ->forBranch($branch)
            ->whereDate('date', $at->toDateString())
            ->orderByRaw('clinic_branch IS NULL')
            ->first();

        return $availability !== null
            && $availability->is_open
            && is_array($availability->slots)
            && array_key_exists($time, $availability->slots);
    }

    public function scopeForBranch(Builder $query, ?string $branch): Builder
    {
        if ($branch === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($branch) {
            $query->where('clinic_branch', $branch)
                ->orWhereNull('clinic_branch');
        });
    }
}

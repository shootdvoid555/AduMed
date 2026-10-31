<?php

namespace App\Support\Reports;

use App\Models\Clinic;
use App\Services\Reports\ReportDefinition;
use App\Support\Rbac\Role;

/**
 * The one place that decides which clinic a report's rows are scoped to.
 * StudentAppointment has no ClinicScope, so every report that reads it (or
 * reads a table without a clinic-aware global scope) must go through here
 * instead of trusting the client's clinic_id.
 */
final class ReportScope
{
    /**
     * Most reports: branch staff are locked to their own clinic regardless of
     * what was requested. Global staff (no clinic, or super admin) may pick
     * any clinic or none (all clinics).
     */
    public static function clinicLock(?int $requested): ?int
    {
        $staff = auth()->user()?->clinicStaff;

        if (! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal()) {
            return $requested;
        }

        return $staff->clinic_id;
    }

    /**
     * University-wide reports (Disease Trend): null (all satellites) is
     * always allowed. A non-null clinic_id is only honored when the user is
     * global or it is their own clinic; otherwise it is replaced with their
     * own clinic rather than ignored outright.
     */
    public static function selectable(?int $requested): ?int
    {
        if ($requested === null) {
            return null;
        }

        $staff = auth()->user()?->clinicStaff;

        if (! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal()) {
            return $requested;
        }

        return $requested === $staff->clinic_id ? $requested : $staff->clinic_id;
    }

    /**
     * Picks clinicLock() or selectable() for the given report, so the
     * export endpoint enforces exactly the same rule as the report page
     * (ReportController::prepare()'s $selectableClinic flag). Disease Trend
     * is the only university-wide ("selectable") report today.
     */
    public static function resolve(ReportDefinition $def, ?int $requested): ?int
    {
        return $def->key() === 'disease-trend'
            ? self::selectable($requested)
            : self::clinicLock($requested);
    }

    /** The dropdown options selectable() will actually honor, built server-side. */
    public static function selectableOptions(): array
    {
        $options = [['id' => null, 'name' => 'All Satellites (university-wide)']];
        $staff = auth()->user()?->clinicStaff;
        $isGlobal = ! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal();

        if ($isGlobal) {
            foreach (Clinic::where('is_active', true)->orderBy('name')->get(['id', 'name']) as $clinic) {
                $options[] = ['id' => $clinic->id, 'name' => $clinic->name];
            }

            return $options;
        }

        if ($staff->clinic_id && $clinic = Clinic::find($staff->clinic_id)) {
            $options[] = ['id' => $clinic->id, 'name' => $clinic->name];
        }

        return $options;
    }

    /**
     * The dropdown options clinicLock() will actually honor: a branch user
     * sees only their own branch (no "All Satellites"), global staff see
     * "All Satellites" plus every active clinic.
     */
    public static function lockedOptions(): array
    {
        $staff = auth()->user()?->clinicStaff;
        $isGlobal = ! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal();

        if ($isGlobal) {
            $options = [['id' => null, 'name' => 'All Satellites (university-wide)']];
            foreach (Clinic::where('is_active', true)->orderBy('name')->get(['id', 'name']) as $clinic) {
                $options[] = ['id' => $clinic->id, 'name' => $clinic->name];
            }

            return $options;
        }

        if ($staff->clinic_id && $clinic = Clinic::find($staff->clinic_id)) {
            return [['id' => $clinic->id, 'name' => $clinic->name]];
        }

        return [];
    }

    /** "All Satellites" or the clinic's name, for report headers and (later) exports. */
    public static function label(?int $clinicId): string
    {
        if ($clinicId === null) {
            return 'All Satellites';
        }

        return Clinic::find($clinicId)?->name ?? 'All Satellites';
    }
}

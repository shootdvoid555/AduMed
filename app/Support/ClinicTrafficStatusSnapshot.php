<?php

namespace App\Support;

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicTrafficStatus;
use App\Services\Rbac\PermissionResolver;
use App\Support\Rbac\Permission;

/**
 * Shared query logic for the clinic master schedule's initial page load and
 * its polling snapshot endpoint, so both agree on exactly the same view/manage
 * rules instead of drifting apart across two controllers.
 */
class ClinicTrafficStatusSnapshot
{
    /**
     * The traffic-status card's data for whichever branch is currently in
     * view — null if the viewer has no effective view access (neither
     * CLINIC_TRAFFIC_STATUS nor CLINIC_TRAFFIC_STATUS_MANAGE), the clinic
     * can't be resolved (no branch selected, or it's not a real/active
     * clinic), or the staff record doesn't exist at all. A null result tells
     * the caller to render/return nothing — never partial/misleading data for
     * a clinic the viewer can't actually confirm.
     *
     * @return array{clinicId: int, branchName: string, status: string, label: string, updatedAt: ?string, canManage: bool}|null
     */
    public static function build(?ClinicStaff $staff, ?string $branch): ?array
    {
        $permissions = app(PermissionResolver::class);

        $canView = $permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS)
            || $permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE);

        if (! $canView || $branch === null) {
            return null;
        }

        $clinic = Clinic::query()->where('name', $branch)->where('is_active', true)->first();

        if (! $clinic) {
            return null;
        }

        // Effective manage access additionally requires a concrete branch of
        // their own — global staff never get write access through this key,
        // no matter what CLINIC_TRAFFIC_STATUS_MANAGE or the branch filter
        // say, matching ClinicTrafficStatusController's own enforcement.
        $canManage = $permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE)
            && $staff !== null
            && ! $staff->isGlobal()
            && $staff->clinic_id === $clinic->id;

        $status = ClinicTrafficStatus::where('clinic_id', $clinic->id)->first();
        $statusValue = $status?->status ?? ClinicTrafficStatus::STATUS_LOW;

        return [
            'clinicId' => $clinic->id,
            'branchName' => $clinic->name,
            'status' => $statusValue,
            'label' => ClinicTrafficStatus::labelFor($statusValue),
            'updatedAt' => $status?->updated_at,
            'canManage' => $canManage,
        ];
    }
}

<?php

namespace App\Services\Rbac;

use App\Models\ClinicStaff;
use App\Support\Rbac\Permission;
use App\Support\Rbac\Role;

class PermissionResolver
{
    /**
     * Effective permission keys for a staff member: role defaults with
     * per-staff overrides applied on top.
     *
     * @return string[]
     */
    public function resolve(?ClinicStaff $staff): array
    {
        // A deactivated account keeps its role row for the record, but it must
        // grant nothing. Strict `=== false` because the column defaults to true
        // and a freshly created model may not have the attribute loaded yet.
        if (! $staff || ! $staff->role || $staff->is_active === false) {
            return [];
        }

        return $this->resolveFor(
            $staff->role,
            $staff->permissionOverrides->pluck('granted', 'permission_key')->all(),
        );
    }

    /**
     * Effective permission keys for a role plus overrides, without a saved
     * staff record — lets staff management check what a change *would* grant
     * before applying it.
     *
     * @param  array<string, bool>  $overrides  permission key => granted
     * @return string[]
     */
    public function resolveFor(?string $role, array $overrides): array
    {
        $defaults = Role::DEFAULT_PERMISSIONS[$role] ?? [];
        $effective = array_fill_keys($defaults, true);

        foreach ($overrides as $permissionKey => $granted) {
            if ($granted) {
                $effective[$permissionKey] = true;
            } else {
                unset($effective[$permissionKey]);
            }
        }

        return array_keys($effective);
    }

    public function has(?ClinicStaff $staff, string $permission): bool
    {
        return in_array($permission, $this->resolve($staff), true);
    }

    /**
     * Whether the staff member may change the schedule (appointments and
     * availability) of $branch. Global staff may change any branch, and
     * only they may act on null (all branches / unassigned). Branch-scoped
     * staff may change their own branch, or another specific branch with
     * CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT. Viewing is a separate question
     * (CLINIC_MASTER_SCHEDULE_BRANCH_FILTER).
     */
    public function canManageBranch(?ClinicStaff $staff, ?string $branch): bool
    {
        if (! $staff || $this->resolve($staff) === []) {
            return false;
        }

        if ($staff->isGlobal()) {
            return true;
        }

        if ($branch === null) {
            return false;
        }

        return $branch === $staff->clinic_branch
            || $this->has($staff, Permission::CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT);
    }

    /**
     * The route name a staff member should land on — after login, and via
     * the navbar logo — given their actual permissions. See
     * Permission::LANDING_ROUTES for the priority order.
     */
    public function landingRouteName(?ClinicStaff $staff): string
    {
        $granted = $this->resolve($staff);

        foreach (Permission::LANDING_ROUTES as $permission => $routeName) {
            if (in_array($permission, $granted, true)) {
                return $routeName;
            }
        }

        return Permission::FALLBACK_ROUTE;
    }
}

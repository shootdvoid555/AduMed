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

        $defaults = Role::DEFAULT_PERMISSIONS[$staff->role] ?? [];
        $effective = array_fill_keys($defaults, true);

        foreach ($staff->permissionOverrides as $override) {
            if ($override->granted) {
                $effective[$override->permission_key] = true;
            } else {
                unset($effective[$override->permission_key]);
            }
        }

        return array_keys($effective);
    }

    public function has(?ClinicStaff $staff, string $permission): bool
    {
        return in_array($permission, $this->resolve($staff), true);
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

<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Services\Rbac\PermissionResolver;
use App\Support\ClinicScheduleSnapshot;
use App\Support\ClinicTrafficStatusSnapshot;
use App\Support\Rbac\Permission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffClinicMasterScheduleController extends Controller
{
    public function __construct(private readonly PermissionResolver $permissions)
    {
    }

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        $ownBranch = $staff?->clinic_branch;

        // The branch-filter permission is independent of whether the staff
        // member is branch-scoped or global-access: it can be granted to a
        // branch-scoped staff member (via the per-staff override) to let them
        // toggle to other branches too, not just staff with clinic_branch = null.
        $canToggleBranch = $this->permissions->has($staff, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

        // With the permission: honor ?branch= if given, otherwise default to
        // the staff member's own branch (null = all branches, for global
        // staff who haven't picked one yet). Without the permission: always
        // locked to their own branch, ignoring any ?branch= query param.
        $branch = $canToggleBranch
            ? ($request->has('branch') ? ($request->query('branch') ?: null) : $ownBranch)
            : $ownBranch;

        $snapshot = ClinicScheduleSnapshot::build($branch);

        $summary = $snapshot['summary'];
        $pendingRequests = $snapshot['pendingRequests'];
        $rejectedRequests = $snapshot['rejectedRequests'];

        $trafficStatus = ClinicTrafficStatusSnapshot::build($staff, $branch);

        return Inertia::render('ClinicStaff/ClinicMasterSchedule', [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'currentStaff' => [
                'name' => $user?->name,
                'employee_id' => $staff?->employee_id,
            ],
            'clinicBranch' => $branch,
            'canToggleBranch' => $canToggleBranch,
            // Whether the branch in view can be changed, plus what the sidebar
            // needs to answer the same per request (it can list several
            // branches). Mirrors PermissionResolver::canManageBranch(); the
            // endpoints enforce it regardless.
            'canManageBranch' => $this->permissions->canManageBranch($staff, $branch),
            'staffBranch' => $ownBranch,
            'canManageOtherBranches' => $this->permissions->has($staff, Permission::CLINIC_CROSS_BRANCH_SCHEDULE_MANAGEMENT),
            // Branch assignment (Staff Management) stores the clinic's full name
            // (e.g. "CS Clinic") in clinic_branch, not a short code — availableBranches
            // must speak the same vocabulary or a staff member's own branch never
            // matches any button. Same source StaffManagementController::index() uses.
            'availableBranches' => Clinic::query()->where('is_active', true)->orderBy('name')->pluck('name'),
            'trafficStatus' => $trafficStatus,
        ]);
    }
}

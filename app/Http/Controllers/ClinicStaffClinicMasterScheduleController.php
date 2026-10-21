<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Models\ClinicStaff;
use App\Models\ClinicTrafficStatus;
use App\Services\Rbac\PermissionResolver;
use App\Support\ClinicScheduleSnapshot;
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

        $trafficStatus = $this->trafficStatusFor($staff, $branch);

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
            // Branch assignment (Staff Management) stores the clinic's full name
            // (e.g. "CS Clinic") in clinic_branch, not a short code — availableBranches
            // must speak the same vocabulary or a staff member's own branch never
            // matches any button. Same source StaffManagementController::index() uses.
            'availableBranches' => Clinic::query()->where('is_active', true)->orderBy('name')->pluck('name'),
            'trafficStatus' => $trafficStatus,
        ]);
    }

    /**
     * The traffic-status card's data for whichever branch is currently in
     * view — null if the viewer has no effective view access (neither
     * CLINIC_TRAFFIC_STATUS nor CLINIC_TRAFFIC_STATUS_MANAGE), the clinic
     * can't be resolved (no branch selected, or it's not a real/active
     * clinic), or the staff record doesn't exist at all. A null prop tells
     * the Vue card to render nothing — never partial/misleading data for a
     * clinic the viewer can't actually confirm.
     *
     * @return array{clinicId: int, branchName: string, status: string, label: string, updatedAt: ?string, canManage: bool}|null
     */
    private function trafficStatusFor(?ClinicStaff $staff, ?string $branch): ?array
    {
        $canView = $this->permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS)
            || $this->permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE);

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
        $canManage = $this->permissions->has($staff, Permission::CLINIC_TRAFFIC_STATUS_MANAGE)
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

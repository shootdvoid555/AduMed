<?php

namespace App\Http\Controllers;

use App\Services\Rbac\PermissionResolver;
use App\Support\ClinicScheduleSnapshot;
use App\Support\Rbac\Permission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffClinicMasterScheduleController extends Controller
{
    private const BRANCHES = ['SV', 'ST', 'CS'];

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

        $canToggleBranch = $ownBranch === null
            && $this->permissions->has($staff, Permission::CLINIC_MASTER_SCHEDULE_BRANCH_FILTER);

        // Global-access staff with the branch-filter permission may toggle the
        // view to any branch via ?branch=; everyone else (scoped staff, or
        // global staff without the permission) sees their own/the aggregate view.
        $branch = $ownBranch ?? ($canToggleBranch ? ($request->query('branch') ?: null) : null);

        $snapshot = ClinicScheduleSnapshot::build($branch);

        $summary = $snapshot['summary'];
        $pendingRequests = $snapshot['pendingRequests'];
        $rejectedRequests = $snapshot['rejectedRequests'];

        return Inertia::render('ClinicStaff/ClinicMasterSchedule', [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'currentStaff' => [
                'name' => $user?->name,
                'position' => $staff?->position,
                'employee_id' => $staff?->employee_id,
            ],
            'clinicBranch' => $branch,
            'canToggleBranch' => $canToggleBranch,
            'availableBranches' => self::BRANCHES,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\ClinicScheduleSnapshot;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffClinicMasterScheduleController extends Controller
{
    private const BRANCHES = ['SV', 'ST', 'CS'];

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        $ownBranch = $staff?->clinic_branch;

        // Global-access staff (clinic_branch = null) may toggle the view to any
        // branch via ?branch=; scoped staff always see their own branch's data.
        $branch = $ownBranch ?? ($request->query('branch') ?: null);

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
            // Only global-access staff get the branch toggle; scoped staff are locked to theirs.
            'canToggleBranch' => $ownBranch === null,
            'availableBranches' => self::BRANCHES,
        ]);
    }
}

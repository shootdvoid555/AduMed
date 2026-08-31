<?php

namespace App\Http\Controllers;

use App\Support\ClinicScheduleSnapshot;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicStaffClinicMasterScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $snapshot = ClinicScheduleSnapshot::build();

        $summary = $snapshot['summary'];
        $pendingRequests = $snapshot['pendingRequests'];
        $rejectedRequests = $snapshot['rejectedRequests'];

        $user = $request->user();
        $staff = $user?->relationLoaded('clinicStaff')
            ? $user->clinicStaff
            : $user?->load('clinicStaff')->clinicStaff;

        return Inertia::render('ClinicStaff/ClinicMasterSchedule', [
            'summary' => $summary,
            'pendingRequests' => $pendingRequests,
            'rejectedRequests' => $rejectedRequests,
            'currentStaff' => [
                'name' => $user?->name,
                'position' => $staff?->position,
                'employee_id' => $staff?->employee_id,
            ],
        ]);
    }
}

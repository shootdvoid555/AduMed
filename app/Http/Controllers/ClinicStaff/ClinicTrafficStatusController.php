<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicTrafficStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lets a branch-scoped staff member set their own clinic's current traffic
 * status. There is no clinic/branch input on this request at all — the
 * target branch is always the authenticated staff member's own assigned
 * branch, never something the client supplies, so there is nothing here for
 * a crafted request to redirect onto another branch.
 *
 * The route is gated by permission:clinic_traffic_status_manage, so a staff
 * member without that permission never reaches this method at all.
 */
class ClinicTrafficStatusController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(ClinicTrafficStatus::STATUSES)],
        ]);

        $staff = $request->user()?->clinicStaff;

        abort_unless($staff && $staff->is_active, 403);
        // Global staff hold no single branch to manage, regardless of which
        // permissions they've been granted — this check is independent of
        // (and cannot be satisfied by) clinic_traffic_status_manage.
        abort_unless(! $staff->isGlobal() && $staff->clinic_id !== null, 403);

        $clinic = Clinic::find($staff->clinic_id);

        abort_unless($clinic && $clinic->is_active, 403);

        $userId = $request->user()->id;

        // A single upsert is one atomic statement: concurrent first-time
        // requests for the same clinic can't create duplicate rows (the
        // clinic_id unique constraint backs the ON CONFLICT), and concurrent
        // status changes simply resolve to whichever commits last — the
        // correct behaviour for "the current status", unlike a counter.
        DB::table('clinic_traffic_statuses')->upsert(
            [[
                'clinic_id' => $clinic->id,
                'status' => $data['status'],
                'updated_by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['clinic_id'],
            ['status', 'updated_by_user_id', 'updated_at'],
        );

        $trafficStatus = ClinicTrafficStatus::where('clinic_id', $clinic->id)->first();

        return response()->json([
            'clinic_id' => $clinic->id,
            'status' => $trafficStatus->status,
            'label' => ClinicTrafficStatus::labelFor($trafficStatus->status),
            'updated_at' => $trafficStatus->updated_at,
        ]);
    }
}

<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicFootTrafficCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lets a branch-scoped staff member bump their own clinic's manually
 * reported foot traffic count up or down. Global staff (clinic_branch is
 * null) can view every branch's count on the dashboard but can never edit
 * one here — editing requires being assigned to that specific branch.
 */
class FootTrafficController extends Controller
{
    public function update(Request $request, Clinic $clinic): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'string', Rule::in(['increment', 'decrement'])],
        ]);

        $staff = $request->user()?->clinicStaff;

        abort_unless($staff && $staff->is_active, 403);
        abort_unless(! $staff->isGlobal() && $staff->clinic_id === $clinic->id, 403);
        // Inactive clinics are excluded from both the staff and patient read
        // lists; the write endpoint must reject them too, or a counter could
        // keep changing on a branch nobody can see it for.
        abort_unless($clinic->is_active, 403);

        $userId = $request->user()->id;
        $extra = ['updated_by_user_id' => $userId, 'updated_at' => now()];

        DB::transaction(function () use ($clinic, $data, $extra) {
            // Safe under concurrent first-access: the unique constraint on
            // clinic_id makes this insert a no-op for every request after
            // the first, rather than racing to create duplicate rows.
            DB::table('clinic_foot_traffic_counters')->insertOrIgnore([
                'clinic_id' => $clinic->id,
                'current_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $query = DB::table('clinic_foot_traffic_counters')->where('clinic_id', $clinic->id);

            if ($data['direction'] === 'increment') {
                $query->increment('current_count', 1, $extra);
            } else {
                // The >= 1 guard is evaluated by the database as part of the
                // same atomic UPDATE, so two concurrent decrements can never
                // both succeed into negative territory.
                $query->where('current_count', '>=', 1)->decrement('current_count', 1, $extra);
            }
        });

        $counter = ClinicFootTrafficCounter::where('clinic_id', $clinic->id)->first();

        return response()->json([
            'clinic_id' => $clinic->id,
            'current_count' => $counter->current_count,
            'level' => ClinicFootTrafficCounter::levelFor($counter->current_count),
            'updated_at' => $counter->updated_at,
        ]);
    }
}

<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Support\Analytics\AnalyticsTables as T;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Lets an administrator review whether an analytics symptom (from the
 * discovered, free-text vocabulary in analytics_dim_symptom) is eligible to
 * contribute to the outbreak cluster table and epidemic curve — entirely
 * separate from the clinical symptom catalog's own activation state
 * (SymptomManagementController), which only governs what a nurse can select
 * in triage. Reviewing eligibility here never touches the catalog, and
 * activating a catalog symptom never touches outbreak eligibility.
 */
class OutbreakSymptomEligibilityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'all' => 'nullable|boolean',
        ]);

        $q = $request->input('q');
        $all = $request->boolean('all');

        // Discovery-first, same convention as the clinical Symptom
        // Management screen: nothing is dumped by default.
        if (!$q && !$all) {
            return response()->json([]);
        }

        $rows = DB::table(T::table(T::DIM_SYMPTOM))
            ->when($q, fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($q) . '%']))
            ->orderBy('name')
            ->limit(200)
            ->get(['symptom_key', 'name', 'is_tracked', 'reviewed_at']);

        return response()->json($rows->map(fn ($row) => $this->present($row))->values());
    }

    /**
     * The only place reviewed_at is ever set — always to "now", always
     * paired with an explicit is_tracked decision from the request. There is
     * no implicit or bulk path to mark a symptom reviewed.
     */
    public function update(Request $request, int $symptomKey): JsonResponse
    {
        $data = $request->validate([
            'is_tracked' => 'required|boolean',
        ]);

        $row = DB::table(T::table(T::DIM_SYMPTOM))->where('symptom_key', $symptomKey)->first();

        if ($row === null) {
            abort(404, 'Symptom not found.');
        }

        DB::table(T::table(T::DIM_SYMPTOM))->where('symptom_key', $symptomKey)->update([
            'is_tracked' => $data['is_tracked'],
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()?->id,
        ]);

        $updated = DB::table(T::table(T::DIM_SYMPTOM))->where('symptom_key', $symptomKey)->first();

        return response()->json($this->present($updated));
    }

    private function present(object $row): array
    {
        $status = $row->reviewed_at === null
            ? 'unreviewed'
            : ((bool) $row->is_tracked ? 'eligible' : 'excluded');

        return [
            'symptom_key' => (int) $row->symptom_key,
            'name' => $row->name,
            'is_tracked' => (bool) $row->is_tracked,
            'reviewed_at' => $row->reviewed_at,
            'status' => $status,
        ];
    }
}

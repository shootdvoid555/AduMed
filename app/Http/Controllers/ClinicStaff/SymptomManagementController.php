<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\Symptom;
use App\Services\SymptomCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SymptomManagementController extends Controller
{
    public function __construct(private readonly SymptomCatalogService $catalog)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'body_region_id' => 'nullable|integer|exists:body_regions,id',
            'q' => 'nullable|string|max:100',
            'all' => 'nullable|boolean',
        ]);

        $bodyRegionId = $request->integer('body_region_id') ?: null;
        $query = $request->input('q');
        $all = $request->boolean('all');

        // Discovery-first: without a region, a search term, or an explicit
        // "show all" request, return nothing rather than dumping the catalog.
        if ($bodyRegionId === null && !$query && !$all) {
            return response()->json([]);
        }

        $symptoms = $this->catalog->search($bodyRegionId, $query, includeInactive: true);

        return response()->json($symptoms->map(fn (Symptom $symptom) => $this->present($symptom))->values());
    }

    public function update(Request $request, Symptom $symptom): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'is_systemic' => 'nullable|boolean',
            'body_region_ids' => 'nullable|array',
            'body_region_ids.*' => 'integer|exists:body_regions,id',
        ]);

        $symptom = $this->catalog->update($symptom, $data);

        return response()->json($this->present($symptom));
    }

    public function activate(Symptom $symptom): JsonResponse
    {
        return response()->json($this->present($this->catalog->setActive($symptom, true)));
    }

    public function deactivate(Symptom $symptom): JsonResponse
    {
        return response()->json($this->present($this->catalog->setActive($symptom, false)));
    }

    private function present(Symptom $symptom): array
    {
        return [
            'id' => $symptom->id,
            'name' => $symptom->name,
            'is_systemic' => $symptom->is_systemic,
            'is_active' => $symptom->is_active,
            'body_region_ids' => $symptom->bodyRegions->pluck('id')->values(),
            'body_regions' => $symptom->bodyRegions->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values(),
        ];
    }
}

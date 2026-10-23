<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\BodyRegion;
use App\Models\Symptom;
use App\Services\SymptomCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Symptom catalog endpoints reachable from the clinical triage page. Any
 * staff member who can reach triage can add a symptom here — this is
 * intentionally not gated behind a stronger permission than the page itself,
 * since adding a catalog entry is not a broader clinical/administrative
 * capability. Editing/deactivating existing symptoms is handled separately
 * by SymptomManagementController under System Settings.
 */
class SymptomController extends Controller
{
    public function __construct(private readonly SymptomCatalogService $catalog)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'body_region_id' => 'nullable|integer|exists:body_regions,id',
            'q' => 'nullable|string|max:100',
        ]);

        $symptoms = $this->catalog->search(
            $request->integer('body_region_id') ?: null,
            $request->input('q'),
        );

        return response()->json($symptoms->map(fn (Symptom $symptom) => $this->present($symptom))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'is_systemic' => 'nullable|boolean',
            'body_region_ids' => 'nullable|array',
            'body_region_ids.*' => 'integer|exists:body_regions,id',
        ]);

        $symptom = $this->catalog->create($data);

        return response()->json($this->present($symptom), 201);
    }

    private function present(Symptom $symptom): array
    {
        return [
            'id' => $symptom->id,
            'name' => $symptom->name,
            'is_systemic' => $symptom->is_systemic,
            'body_region_ids' => $symptom->bodyRegions->pluck('id')->values(),
        ];
    }
}

<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicStaff\StoreOutbreakReviewRequest;
use App\Models\OutbreakReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Confirm or dismiss one episode of a tripped outbreak-detection rule.
 * AnalyticsQueryService::clusters() reads these back by the same stable key
 * (symptom, unit type/name, patient type, episode start) to turn a Warning
 * into an Outbreak or a Dismissed row for that episode only.
 */
class OutbreakReviewController extends Controller
{
    public function store(StoreOutbreakReviewRequest $request): JsonResponse
    {
        $data = $request->validated();
        $staffId = $request->user()?->clinicStaff?->id;

        $review = OutbreakReview::updateOrCreate(
            [
                'symptom_name' => $data['symptom'],
                'unit_type' => $data['unit_type'],
                'unit_name' => $data['unit_name'],
                'patient_type' => $data['patient_type'],
                'episode_start' => $data['episode_start'],
            ],
            [
                'episode_end' => $data['episode_end'] ?? null,
                'status' => $data['decision'],
                'decided_by' => $staffId,
                'decided_at' => now(),
                'note' => $data['note'] ?? null,
            ],
        );

        return response()->json($this->present($review));
    }

    public function destroy(Request $request, OutbreakReview $outbreak_review): JsonResponse
    {
        $outbreak_review->delete();

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function present(OutbreakReview $review): array
    {
        $review->loadMissing('decidedBy.user');

        return [
            'id' => $review->id,
            'status' => $review->status,
            'by' => $review->decidedBy?->user?->name ?? 'Unknown',
            'at' => $review->decided_at->toIso8601String(),
            'note' => $review->note,
        ];
    }
}

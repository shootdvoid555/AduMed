<?php

namespace App\Listeners;

use App\Events\OutbreakThresholdExceededEvent;
use App\Models\ClinicStaff;
use App\Notifications\OutbreakAlertNotification;
use App\Support\Rbac\Role;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class NotifyClinicAdminsOfOutbreak implements ShouldQueue
{
    private const CACHE_KEY_ALERTED_AREAS = 'outbreak_analytics:alerted_areas';

    private const CACHE_TTL_SECONDS = 60 * 60 * 24 * 7;

    /**
     * Send an OutbreakAlertNotification to clinic admins for every college/department
     * that has newly crossed the 5.0% attack-rate threshold. Dry runs of previously
     * alerted areas are suppressed to avoid alert fatigue on every scheduled cycle.
     */
    public function handle(OutbreakThresholdExceededEvent $event): void
    {
        $activeAreas = $event->outbreakAreas->mapWithKeys(fn (array $area): array => [
            $this->areaKey($area) => [
                'college' => $area['college'],
                'department' => $area['department'] ?? null,
                'new_cases' => $area['new_cases'],
                'population_at_risk' => $area['population_at_risk'],
                'attack_rate' => $area['attack_rate'],
            ],
        ]);

        $alertedAreas = Cache::get(self::CACHE_KEY_ALERTED_AREAS, []);

        $newlyCrossedAreas = $activeAreas->reject(fn (array $area, string $key): bool => isset($alertedAreas[$key]));

        if ($newlyCrossedAreas->isEmpty()) {
            Log::info('NotifyClinicAdminsOfOutbreak: No newly crossed thresholds; skipping notifications.', [
                'persistent_outbreaks' => $activeAreas->count(),
            ]);

            return;
        }

        $admins = ClinicStaff::whereIn('role', [Role::SUPER_ADMIN, Role::DIRECTOR])
            ->where('is_active', true)
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter();

        if ($admins->isEmpty()) {
            Log::warning('NotifyClinicAdminsOfOutbreak: No active clinic admins found; skipping notifications.', [
                'new_outbreaks' => $newlyCrossedAreas->count(),
            ]);
        } else {
            Notification::send($admins, new OutbreakAlertNotification(
                $event->summary,
                $newlyCrossedAreas->values()->all(),
            ));
        }

        $mergedAreas = $activeAreas->all();

        Cache::put(self::CACHE_KEY_ALERTED_AREAS, $mergedAreas, self::CACHE_TTL_SECONDS);

        Log::warning('NotifyClinicAdminsOfOutbreak: Outbreak alerts dispatched to clinic admins.', [
            'notified_areas' => $newlyCrossedAreas->count(),
            'total_active_areas' => count($mergedAreas),
        ]);
    }

    private function areaKey(array $area): string
    {
        return "{$area['college']}|{$area['department']}";
    }
}

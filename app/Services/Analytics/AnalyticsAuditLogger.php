<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Records patient-level access to analytics: who, which role, when, which
 * filters. It never stores names or full patient IDs.
 */
class AnalyticsAuditLogger
{
    public function log(Request $request, string $action, array $filters, ?int $rowCount = null): void
    {
        /** @var User|null $user */
        $user = $request->user();

        AnalyticsAuditLog::create([
            'user_id' => $user?->id,
            'role' => $user?->clinicStaff?->role,
            'action' => $action,
            'filters' => $filters,
            'row_count' => $rowCount,
            'ip_address' => $request->ip(),
        ]);
    }
}

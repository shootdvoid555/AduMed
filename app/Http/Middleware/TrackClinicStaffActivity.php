<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackClinicStaffActivity
{
    /**
     * Refresh the authenticated clinic staff member's "last seen" heartbeat,
     * throttled so we're not writing to the database on every request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        $staff = $user?->relationLoaded('clinicStaff') ? $user->clinicStaff : $user?->clinicStaff;

        if ($staff && (! $staff->last_seen_at || $staff->last_seen_at->lt(now()->subSeconds(60)))) {
            $staff->forceFill(['last_seen_at' => now()])->save();
        }

        return $next($request);
    }
}

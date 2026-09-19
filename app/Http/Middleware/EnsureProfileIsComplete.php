<?php

namespace App\Http\Middleware;

use App\Models\Student;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProfileIsComplete
{
    /**
     * Routes a patient must always be able to reach, even with an incomplete profile.
     */
    private const ALLOWED_ROUTES = [
        'student.profile.complete',
        'student.profile.complete.store',
        'employee.profile.complete',
        'employee.profile.complete.store',
    ];

    /**
     * Force a patient (student or employee) to supply their birthdate and
     * change their initial staff-assigned password (flagged by
     * must_change_password; a missing birthdate also sends them here) before using the portal.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $patient = $request->user('student') ?? $request->user('employee');

        if ($patient && ($patient->must_change_password || $patient->birthdate === null) && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            $routeName = $patient instanceof Student ? 'student.profile.complete' : 'employee.profile.complete';

            return redirect()->route($routeName);
        }

        return $next($request);
    }
}

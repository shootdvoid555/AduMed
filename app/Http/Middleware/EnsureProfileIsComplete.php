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
     * Send a patient (student or employee) to profile setup before using the
     * portal while their account is still flagged must_change_password (never
     * activated) or password_change_required (staff set the password), or
     * while their birthdate is missing.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $patient = $request->user('student') ?? $request->user('employee');

        if ($patient && ($patient->must_change_password || $patient->password_change_required || $patient->birthdate === null) && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            $routeName = $patient instanceof Student ? 'student.profile.complete' : 'employee.profile.complete';

            return redirect()->route($routeName);
        }

        return $next($request);
    }
}

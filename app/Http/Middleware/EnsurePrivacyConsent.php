<?php

namespace App\Http\Middleware;

use App\Support\PrivacyPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePrivacyConsent
{
    /**
     * Routes a patient must always be able to reach, even without current
     * consent on file.
     */
    private const ALLOWED_ROUTES = [
        'patient.privacy-consent.show',
        'patient.privacy-consent.store',
        'patient.logout',
        'privacy-policy',
        'student.profile.complete',
        'student.profile.complete.store',
        'employee.profile.complete',
        'employee.profile.complete.store',
    ];

    /**
     * Send an already-activated patient (student or employee) to the privacy
     * consent page if they have no recorded consent for the current policy
     * version. Placed after `profile.complete` in the route middleware
     * stack, so a patient still mid first-login never reaches this check
     * twice over.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $patient = $request->user('student') ?? $request->user('employee');

        if ($patient && ! PrivacyPolicy::hasConsented($patient) && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            return redirect()->route('patient.privacy-consent.show');
        }

        return $next($request);
    }
}

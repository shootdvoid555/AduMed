<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Support\PrivacyPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The consent gate for a patient who was already active before this policy
 * version, or who has not yet accepted it. First-login patients consent as
 * part of PatientProfileSetup instead; this page is for everyone else.
 */
class PrivacyConsentController extends Controller
{
    use ResolvesPatient;

    public function show(Request $request): Response
    {
        return Inertia::render('Patient/PrivacyConsent', [
            'patientName' => $this->resolvePatient($request)->name,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'privacy_consent' => ['accepted'],
        ]);

        $patient = $this->resolvePatient($request);

        PrivacyPolicy::record($patient, $request->ip());

        $routeName = $this->patientType($patient) === 'student' ? 'student.home' : 'employee.home';

        return redirect()->intended(route($routeName));
    }
}

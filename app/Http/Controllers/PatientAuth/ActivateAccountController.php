<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Student;
use App\Support\PatientProfileSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account activation from the signed link in PatientAccountCreatedNotification.
 *
 * A bespoke signed route rather than Laravel's password broker: config/auth.php
 * defines only a `users` provider, so students and employees would each need
 * their own broker and password_reset_tokens table — more moving parts for no
 * gain, since the signature already proves the link came from us and the route
 * is both signed and rate limited.
 *
 * The form collects the same verified details + password the normal
 * profile-completion flow does (see PatientProfileSetup), so an activated
 * account arrives complete and checked by the patient.
 */
class ActivateAccountController extends Controller
{
    public function create(Request $request, string $type, string $id): Response|RedirectResponse
    {
        $patient = $this->resolvePatient($type, $id);

        if ($patient === null) {
            return redirect()->route('patient.login')
                ->with('status', 'That activation link is no longer valid. Please contact the clinic.');
        }

        return Inertia::render('Auth/ActivateAccount', [
            ...PatientProfileSetup::props($patient),
            'activateUrl' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, string $type, string $id): RedirectResponse
    {
        $patient = $this->resolvePatient($type, $id);

        if ($patient === null) {
            return redirect()->route('patient.login')
                ->with('status', 'That activation link is no longer valid. Please contact the clinic.');
        }

        $validated = $request->validate(PatientProfileSetup::rules($patient));

        PatientProfileSetup::complete($patient, $validated, $request->ip());

        $guard = $patient instanceof Student ? 'student' : 'employee';

        // Same as patient login: a staff session in this browser must not
        // survive into the patient one.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auth::guard($guard)->login($patient);
        $request->session()->regenerate();

        return redirect()
            ->route($guard.'.home')
            ->with('status', 'Your account is now active.');
    }

    /**
     * The patient this link may still activate, or null. An already-activated
     * account (must_change_password cleared, by activation or profile
     * completion) is treated as an invalid link: `signed` proves the
     * URL is genuine, not that it hasn't been used, and store() would
     * otherwise let any holder of an old link reset the password and email
     * and be signed straight in. A deactivated account is likewise refused,
     * so a still-valid link can't sign it in.
     */
    private function resolvePatient(string $type, string $id): Student|Employee|null
    {
        $patient = match ($type) {
            'student' => Student::find($id),
            'employee' => Employee::find($id),
            default => null,
        };

        return $patient?->must_change_password && $patient->is_active !== false ? $patient : null;
    }
}

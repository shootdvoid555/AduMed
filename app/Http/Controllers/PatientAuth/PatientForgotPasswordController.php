<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Services\PatientPasswordReset\PatientPasswordResetCodeService;
use App\Services\PatientPasswordReset\ResetCodeDeliveryFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientForgotPasswordController extends Controller
{
    public function __construct(
        private PatientPasswordResetCodeService $service
    ) {}

    public function create(): Response
    {
        return Inertia::render('PatientAuth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $patient = $this->service->findPatientByEmail($validated['email']);

        if ($patient) {
            try {
                $this->service->issue($patient);
            } catch (ResetCodeDeliveryFailed) {
                // Logged by the service. The answer stays the same either
                // way: anything else would reveal that the email is on file.
            }
        }

        // Generic response regardless of whether email was found
        $request->session()->put('patient_password_reset.email', $validated['email']);

        return redirect()
            ->route('patient.password.verify')
            ->with('status', 'If that email is on file, we\'ve sent a verification code.');
    }
}

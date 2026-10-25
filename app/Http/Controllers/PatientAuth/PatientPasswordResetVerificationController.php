<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Services\PatientPasswordReset\PatientPasswordResetCodeService;
use App\Services\PatientPasswordReset\ResetCodeDeliveryFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class PatientPasswordResetVerificationController extends Controller
{
    public function __construct(
        private PatientPasswordResetCodeService $service
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get('patient_password_reset.email');

        if (! $email) {
            return redirect()->route('patient.password.request');
        }

        return Inertia::render('PatientAuth/VerifyCode', [
            'email' => $email,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $email = $request->session()->get('patient_password_reset.email');

        if (! $email) {
            return redirect()->route('patient.password.request');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $patient = $this->service->findPatientByEmail($email);

        if (! $patient || ! $this->service->verify($patient, $validated['code'])) {
            return back()
                ->withErrors(['code' => 'The verification code is invalid or has expired.'])
                ->withInput();
        }

        $patientType = $patient instanceof \App\Models\Student ? 'student' : 'employee';

        $request->session()->put([
            'patient_password_reset.verified_type' => $patientType,
            'patient_password_reset.verified_number' => $patient->getKey(),
            'patient_password_reset.verified_at' => now(),
        ]);

        return redirect()->route('patient.password.reset');
    }

    public function resend(Request $request): RedirectResponse
    {
        $email = $request->session()->get('patient_password_reset.email');

        if (! $email) {
            return redirect()->route('patient.password.request');
        }

        $throttleKey = 'patient-password-resend-'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 1, 60)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['code' => "Please wait {$seconds} seconds before requesting another code."]);
        }

        $patient = $this->service->findPatientByEmail($email);

        if ($patient) {
            try {
                $this->service->issue($patient);
            } catch (ResetCodeDeliveryFailed) {
                // Logged by the service; the answer stays generic.
            }
        }

        RateLimiter::hit($throttleKey);

        return back()
            ->with('status', 'If that email is on file, we\'ve sent a new verification code.');
    }
}

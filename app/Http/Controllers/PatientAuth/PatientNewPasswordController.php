<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Services\Audit\Audit;
use App\Support\Auth\AuthLogPseudonym;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PatientNewPasswordController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $verifiedAt = $request->session()->get('patient_password_reset.verified_at');

        if (! $verifiedAt || Carbon::parse($verifiedAt)->addMinutes(15)->isPast()) {
            return redirect()->route('patient.password.request')
                ->with('status', 'Your verification has expired. Please start over.');
        }

        return Inertia::render('PatientAuth/ResetPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $verifiedType = $request->session()->get('patient_password_reset.verified_type');
        $verifiedNumber = $request->session()->get('patient_password_reset.verified_number');
        $verifiedAt = $request->session()->get('patient_password_reset.verified_at');

        if (! $verifiedType || ! $verifiedNumber || ! $verifiedAt || Carbon::parse($verifiedAt)->addMinutes(15)->isPast()) {
            return redirect()->route('patient.password.request')
                ->with('status', 'Your verification has expired. Please start over.');
        }

        $patient = match ($verifiedType) {
            'student' => Student::find($verifiedNumber),
            'employee' => Employee::find($verifiedNumber),
            default => null,
        };

        // A pending account is activated only through its signed link (see
        // PatientPasswordResetCodeService::findPatientByEmail()), so it is
        // refused here too, with the same answer as a missing one.
        if (! $patient || $patient->must_change_password) {
            return redirect()->route('patient.password.request')
                ->with('status', 'Patient not found. Please start over.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        // The patient's own password now, so any staff-set one is replaced.
        $patient->update([
            'password' => Hash::make($validated['password']),
            'password_change_required' => false,
        ]);

        // Same convention as other patient events: no patient number, only a
        // keyed pseudonym that the authentication logs also use.
        Audit::record(AuditLog::AUTH_PASSWORD_CHANGED, null, [
            'by' => 'self',
            'flow' => 'patient_forgot',
            'patient_type' => $patient instanceof Employee ? 'employee' : 'student',
            'account' => AuthLogPseudonym::account($patient instanceof Employee ? 'employee' : 'student', (string) $patient->getKey()),
        ]);

        // Drop the verified state and move to a fresh session id, retiring the
        // old one, so the session that redeemed the code can't reset again.
        $request->session()->forget('patient_password_reset');
        $request->session()->regenerate(true);

        return redirect()
            ->route('patient.login')
            ->with('status', 'Your password has been reset. Please log in with your new password.');
    }
}

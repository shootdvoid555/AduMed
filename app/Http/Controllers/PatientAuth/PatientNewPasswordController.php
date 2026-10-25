<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientNewPasswordController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $verifiedAt = $request->session()->get('patient_password_reset.verified_at');

        if (! $verifiedAt || now()->diffInMinutes($verifiedAt) > 15) {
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

        if (! $verifiedType || ! $verifiedNumber || ! $verifiedAt || now()->diffInMinutes($verifiedAt) > 15) {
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
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $patient->update(['password' => Hash::make($validated['password'])]);

        $request->session()->forget('patient_password_reset.*');

        return redirect()
            ->route('patient.login')
            ->with('status', 'Your password has been reset. Please log in with your new password.');
    }
}

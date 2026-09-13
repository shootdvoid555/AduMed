<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
 * The form collects the same birthdate + password the normal profile-completion
 * flow does, so an activated account arrives complete.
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
            'patientName' => $patient->name,
            'patientPhone' => $patient->phone,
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

        $validated = $request->validate([
            'birthdate' => ['required', 'date', 'before:today'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:32', new PhilippineMobileNumber],
        ]);

        $patient->update(array_filter([
            'birthdate' => $validated['birthdate'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
        ], fn ($value): bool => $value !== null));

        $guard = $patient instanceof Student ? 'student' : 'employee';

        Auth::guard($guard)->login($patient);
        $request->session()->regenerate();

        return redirect()
            ->route($guard.'.appointments.index')
            ->with('status', 'Your account is now active.');
    }

    private function resolvePatient(string $type, string $id): Student|Employee|null
    {
        return match ($type) {
            'student' => Student::find($id),
            'employee' => Employee::find($id),
            default => null,
        };
    }
}

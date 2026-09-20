<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileCompletionController extends Controller
{
    /**
     * Display the "complete your profile" form (birthdate + password change)
     * a patient must fill in the first time they access their own account.
     */
    public function edit(Request $request): Response
    {
        $patient = $request->user('student') ?? $request->user('employee');

        return Inertia::render('Auth/CompleteProfile', [
            'patientName' => $patient->name,
            'patientPhone' => $patient->phone,
            'patientBirthdate' => $patient->birthdate?->toDateString(),
        ]);
    }

    /**
     * Verify the patient's initial (staff-assigned) password, then store
     * their birthdate and new password.
     */
    public function update(Request $request): RedirectResponse
    {
        $patient = $request->user('student') ?? $request->user('employee');

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'birthdate' => ['required', 'date', 'before:today'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['required', 'string', 'max:32', new PhilippineMobileNumber],
        ]);

        if (! Hash::check($validated['current_password'], $patient->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The provided password is incorrect.',
            ]);
        }

        $patient->update([
            'birthdate' => $validated['birthdate'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'],
            'must_change_password' => false,
        ]);

        $routeName = $patient instanceof Student ? 'student.home' : 'employee.home';

        return redirect()->route($routeName)->with('status', 'Profile completed.');
    }
}

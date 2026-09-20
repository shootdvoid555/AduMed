<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\PatientProfileSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileCompletionController extends Controller
{
    /**
     * Display the first-login form: review/correct the details the clinic
     * entered, fill in any that are missing, and replace the initial password.
     */
    public function edit(Request $request): Response
    {
        $patient = $request->user('student') ?? $request->user('employee');

        return Inertia::render('Auth/CompleteProfile', PatientProfileSetup::props($patient));
    }

    /**
     * Verify the patient's initial (staff-assigned) password, then store their
     * verified details and new password.
     */
    public function update(Request $request): RedirectResponse
    {
        $patient = $request->user('student') ?? $request->user('employee');

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            ...PatientProfileSetup::rules($patient),
        ]);

        if (! Hash::check($validated['current_password'], $patient->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The provided password is incorrect.',
            ]);
        }

        PatientProfileSetup::complete($patient, $validated);

        $routeName = $patient instanceof Student ? 'student.home' : 'employee.home';

        return redirect()->route($routeName)->with('status', 'Profile completed.');
    }
}

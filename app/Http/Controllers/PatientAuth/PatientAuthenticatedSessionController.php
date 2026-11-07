<?php

namespace App\Http\Controllers\PatientAuth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PatientAuth\PatientLoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

class PatientAuthenticatedSessionController extends Controller
{
    /**
     * Display the unified patient (student or employee) login view.
     */
    public function create(): Response
    {
        return Inertia::render('PatientAuth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming patient authentication request. The id_number's
     * length (9 = student, 10 = employee) determines which guard to use.
     */
    public function store(PatientLoginRequest $request): RedirectResponse|\Illuminate\Http\Response
    {
        // Log out web guard and invalidate session before authenticating as a patient
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->authenticate();
        $request->session()->regenerate();

        $destination = $request->guardName() === 'student' ? '/student/home' : '/employee/home';

        return Inertia::location(url($destination));
    }

    /**
     * Destroy whichever patient guard (student or employee) is currently authenticated.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if (Auth::guard('student')->check()) {
            Auth::guard('student')->logout();
        }

        if (Auth::guard('employee')->check()) {
            Auth::guard('employee')->logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // After invalidate(): the flag lives in the new session. See
        // PreventAuthenticatedPageCaching.
        Inertia::clearHistory();

        return redirect()->route('patient.login');
    }
}

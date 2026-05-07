<?php

namespace App\Http\Controllers\StudentAuth;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentAuth\StudentLoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

class StudentAuthenticatedSessionController extends Controller
{
    /**
     * Display the student login view.
     */
    public function create(): Response
    {
        return Inertia::render('StudentAuth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming student authentication request.
     */
    public function store(StudentLoginRequest $request): RedirectResponse|\Illuminate\Http\Response
    {
        // Log out web guard and invalidate session before authenticating as student
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->authenticate();
        $request->session()->regenerate();

        return Inertia::location(url('/student/appointments'));
    }

    /**
     * Destroy an authenticated student session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('student')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('student.login');
    }
}
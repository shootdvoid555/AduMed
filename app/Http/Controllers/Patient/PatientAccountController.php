<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\UpdatePatientContactRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Student;
use App\Services\PatientPasswordReset\PatientPasswordResetCodeService;
use App\Services\Audit\Audit;
use App\Services\PatientPasswordReset\ResetCodeDeliveryFailed;
use App\Support\Auth\AuthLogPseudonym;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account management for patients. The staff-facing ProfileController is
 * bound to the web guard and cannot serve these two, so this is the patient
 * equivalent — minus account deletion, since clinic records must not be
 * destroyable by the patient they describe.
 */
class PatientAccountController extends Controller
{
    use ResolvesPatient;

    public function __construct(
        private PatientPasswordResetCodeService $service
    ) {}

    public function edit(Request $request): Response
    {
        $patient = $this->resolvePatient($request);

        return Inertia::render('Patient/Account', [
            ...$this->patientProps($patient),
            'contact' => [
                'email' => $patient->email,
            ],
            'preferences' => [
                'email_opt_out' => (bool) $patient->email_opt_out,
            ],
            'details' => $this->readOnlyDetails($patient),
            'status' => session('status'),
        ]);
    }

    public function update(UpdatePatientContactRequest $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $patient->update($request->safe()->only(['email']));

        return $this->backToAccount($patient, 'Contact details updated.');
    }

    // The patient is signed in here, so saying a code is already on its way
    // reveals nothing — unlike the logged-out forgot-password flow.
    // Signed in, so saying the send failed reveals nothing either.
    private const CODE_SEND_FAILED_MESSAGE = "We couldn't send a verification code right now. Please try again in a few minutes.";

    private const CODE_COOLDOWN_MESSAGE = 'A verification code was sent less than a minute ago. Check your email, or wait a minute to request another.';

    public function sendPasswordResetCode(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        try {
            $issued = $this->service->issue($patient);
        } catch (ResetCodeDeliveryFailed) {
            return $this->backToAccount($patient, self::CODE_SEND_FAILED_MESSAGE);
        }

        if (! $issued) {
            return $this->backToAccount($patient, self::CODE_COOLDOWN_MESSAGE);
        }

        return $this->backToAccount($patient, 'A verification code has been sent to your email.');
    }

    public function resendPasswordResetCode(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        try {
            $issued = $this->service->issue($patient);
        } catch (ResetCodeDeliveryFailed) {
            return $this->backToAccount($patient, self::CODE_SEND_FAILED_MESSAGE);
        }

        if (! $issued) {
            return $this->backToAccount($patient, self::CODE_COOLDOWN_MESSAGE);
        }

        return $this->backToAccount($patient, 'A new verification code has been sent to your email.');
    }

    public function verifyPasswordResetCode(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        if (! $this->service->verify($patient, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'The verification code is invalid or has expired.',
            ]);
        }

        $request->session()->put('patient_password_reset.logged_in_verified_at', now());

        return $this->backToAccount($patient, 'Code verified. You may now set a new password.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $verifiedAt = $request->session()->get('patient_password_reset.logged_in_verified_at');
        if (! $verifiedAt || Carbon::parse($verifiedAt)->addMinutes(15)->isPast()) {
            throw ValidationException::withMessages([
                'password' => 'Your verification has expired. Please request a new code.',
            ]);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        // Password only: this route sits behind profile.complete, so a pending
        // patient never reaches it, and changing a password activates nothing.
        $patient->update([
            'password' => Hash::make($validated['password']),
            'password_change_required' => false,
        ]);

        // Same convention as other patient events: no patient number, only a
        // keyed pseudonym that the authentication logs also use.
        Audit::record(AuditLog::AUTH_PASSWORD_CHANGED, null, [
            'by' => 'self',
            'flow' => 'patient_account',
            'patient_type' => $patient instanceof Employee ? 'employee' : 'student',
            'account' => AuthLogPseudonym::account($patient instanceof Employee ? 'employee' : 'student', (string) $patient->getKey()),
        ]);

        $request->session()->forget('patient_password_reset');
        $request->session()->regenerate();

        return $this->backToAccount($patient, 'Password updated.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $patient->update($request->validate([
            'email_opt_out' => ['required', 'boolean'],
        ]));

        return $this->backToAccount($patient, 'Notification preferences updated.');
    }

    /**
     * Fields the clinic owns: the patient can see them but corrections go
     * through the registrar or the clinic, not this form.
     *
     * @return array<int, array<string, string|null>>
     */
    private function readOnlyDetails(Student|Employee $patient): array
    {
        $details = [
            ['label' => $patient instanceof Student ? 'Student number' : 'Employee number', 'value' => (string) $patient->getKey()],
            ['label' => 'Name', 'value' => $patient->name],
            ['label' => 'Birthdate', 'value' => $patient->birthdate?->format('F j, Y')],
        ];

        if ($patient instanceof Student) {
            $details[] = ['label' => 'College', 'value' => $patient->college?->name];
            $details[] = ['label' => 'Department', 'value' => $patient->department];
            $details[] = ['label' => 'Program', 'value' => $patient->program];
            $details[] = ['label' => 'Scholarship', 'value' => $patient->is_scholar ? ($patient->scholar_type ?: 'Scholar') : null];
        } else {
            $details[] = ['label' => 'Department', 'value' => $patient->department?->name];
        }

        return $details;
    }

    private function backToAccount(Student|Employee $patient, string $status): RedirectResponse
    {
        return redirect()
            ->route($this->patientType($patient).'.account.edit')
            ->with('status', $status);
    }
}

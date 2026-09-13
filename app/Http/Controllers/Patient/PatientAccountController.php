<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\ResolvesPatient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\UpdatePatientContactRequest;
use App\Models\Employee;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

    public function edit(Request $request): Response
    {
        $patient = $this->resolvePatient($request);

        return Inertia::render('Patient/Account', [
            ...$this->patientProps($patient),
            'contact' => [
                'email' => $patient->email,
                'phone' => $patient->phone,
            ],
            'preferences' => [
                'sms_opt_out' => (bool) $patient->sms_opt_out,
                'email_opt_out' => (bool) $patient->email_opt_out,
            ],
            'details' => $this->readOnlyDetails($patient),
            'status' => session('status'),
        ]);
    }

    public function update(UpdatePatientContactRequest $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        // PhoneNumberCast normalises the number on write, so what lands in the
        // column is already in the shape the SMS provider expects.
        $patient->update($request->validated());

        return $this->backToAccount($patient, 'Contact details updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        // Not the `current_password` rule: it resolves the default guard, and
        // these patients are authenticated on the student/employee guards.
        if (! Hash::check($validated['current_password'], $patient->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The provided password is incorrect.',
            ]);
        }

        $patient->update(['password' => $validated['password']]);

        $request->session()->regenerate();

        return $this->backToAccount($patient, 'Password updated.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $patient = $this->resolvePatient($request);

        $patient->update($request->validate([
            'sms_opt_out' => ['required', 'boolean'],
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
            $details[] = ['label' => 'College', 'value' => $patient->college];
            $details[] = ['label' => 'Department', 'value' => $patient->department];
            $details[] = ['label' => 'Program', 'value' => $patient->program];
            $details[] = ['label' => 'Scholarship', 'value' => $patient->is_scholar ? ($patient->scholar_type ?: 'Scholar') : null];
        } else {
            $details[] = ['label' => 'Department', 'value' => $patient->department];
            $details[] = ['label' => 'Role', 'value' => $patient->role];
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

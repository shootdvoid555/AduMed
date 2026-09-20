<?php

namespace App\Http\Requests\ClinicStaff;

use App\Rules\PhilippineMobileNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Validation for the inline "patient not found" registration on Clinical Triage.
 *
 * Same shape as the full registration form, with the contact details relaxed to
 * optional: a walk-in is standing at the counter and staff should not have to
 * turn them away for want of an email address. Nothing downstream breaks —
 * both roster tables allow NULL contact columns, and
 * PatientAccountCreatedNotification::via() already returns no channels when
 * there is nowhere to send the invite. The patient signs in with the initial
 * password staff tell them how to build (it is never displayed) and fills in
 * the missing contact details on the first-login profile step.
 */
class QuickRegisterPatientRequest extends StorePatientRegistrationRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            // Supplied by prepareForValidation(), but still checked in case a
            // caller sends one explicitly.
            'patient_type' => ['nullable', 'string', 'in:student,employee'],
            'email' => array_merge(['nullable'], array_slice(parent::rules()['email'], 1)),
            'phone' => ['nullable', 'string', 'max:32', new PhilippineMobileNumber],
            'birthdate' => ['nullable', 'date', 'before:today'],
        ]);
    }

    /**
     * Triage has a single search box serving both rosters, so the number the
     * staff member typed always arrives as student_number regardless of who it
     * belongs to. Route it by length — employee numbers are 10 digits, student
     * numbers 9 — so the unique/digits rules below are checked against the
     * right table.
     */
    protected function prepareForValidation(): void
    {
        if (filled($this->input('patient_type'))) {
            return;
        }

        $identifier = trim((string) ($this->input('student_number') ?? $this->input('employee_number') ?? ''));

        if ($identifier === '') {
            return;
        }

        $isEmployee = strlen($identifier) === 10;

        // Cast back to an int so the registered patient's key — and so the `id`
        // this endpoint hands the triage page — has the same type the patient
        // search endpoint returns.
        $identifier = ctype_digit($identifier) ? (int) $identifier : $identifier;

        // Drop rather than null out the roster we are not using: a present-but-null
        // number would still be put through that roster's integer/digits rules.
        // Goes through replace() so it lands on whichever bag is actually backing
        // this request — triage posts JSON, the form page posts a form.
        $this->replace(array_merge(
            Arr::except($this->all(), ['student_number', 'employee_number']),
            [
                'patient_type' => $isEmployee ? 'employee' : 'student',
                $isEmployee ? 'employee_number' : 'student_number' => $identifier,
            ],
        ));
    }
}

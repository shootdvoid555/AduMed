<?php

namespace App\Http\Requests\StudentAuth;

use App\Models\Clinic;
use App\Models\ClinicAvailability;
use App\Models\StudentAppointment;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudentAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // No full_name / id_number: the appointment's identity comes from the
            // signed-in patient (see StudentAppointmentController::store()), so
            // whatever the form sends for them is ignored.
            //
            // The booking page only offers open slots, but that is the client's
            // say-so; the server re-checks the slot is one the clinic opened.
            // Slot exclusivity is per branch and lives in StudentAppointment::slotIsTaken(),
            // which also accounts for slots held by an outstanding reschedule offer —
            // a plain unique rule on scheduled_at cannot see those.
            'scheduled_at' => ['bail', 'required', 'date', 'after:now', function ($attribute, $value, $fail): void {
                $branch = $this->input('clinic_branch');
                $horizonDays = config('clinic.booking_horizon_days');

                if (Carbon::parse($value)->startOfDay()->gt(Carbon::today()->addDays($horizonDays))) {
                    $fail("Appointments can be booked at most {$horizonDays} days ahead.");

                    return;
                }

                if (! is_string($branch) || ! ClinicAvailability::isSlotBookable(Carbon::parse($value), $branch)) {
                    $fail('This time slot is not open for booking.');

                    return;
                }

                if (StudentAppointment::slotIsTaken($value, $branch)) {
                    $fail('This time slot is already booked.');
                }
            }],
            'appointment_type' => ['required', 'string', 'in:Cleaning,Pasta,General'],
            'clinic_branch' => ['required', 'string', Rule::in(
                Clinic::query()->where('is_active', true)->where('accepts_appointments', true)->pluck('name')
            )],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Add the per-patient limits (pending General cap, dental once per
     * semester) after the standard rules pass.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $patient = $this->user('student') ?? $this->user('employee');

            // Re-checked under a lock in StudentAppointmentController::store();
            // this early check just gives the normal validation response.
            if ($this->input('appointment_type') === 'General'
                && $patient !== null
                && StudentAppointment::pendingGeneralLimitReached($patient)) {
                $validator->errors()->add('appointment_type', self::pendingGeneralLimitMessage());
            }
        });

        $validator->after(function ($validator): void {
            if (! $this->isSemesterLimitedAppointment()) {
                return;
            }

            $semesterKey = $this->semesterKey();

            if ($semesterKey === null) {
                return;
            }

            /** @var \App\Models\Student|\App\Models\Employee|null $patient */
            $patient = $this->user('student') ?? $this->user('employee');

            if ($patient === null) {
                return;
            }

            $numberColumn = $patient instanceof \App\Models\Student ? 'student_number' : 'employee_number';

            $alreadyBooked = StudentAppointment::query()
                ->where($numberColumn, $patient->getKey())
                ->whereIn('appointment_type', StudentAppointment::DENTAL_SERVICE_TYPES)
                ->where('type_semester', $semesterKey)
                ->whereNotIn('status', ['cancelled', 'rejected', 'rescheduled'])
                ->exists();

            if ($alreadyBooked) {
                $validator->errors()->add(
                    'appointment_type',
                    'You already have a dental appointment booked for this semester. Cancel it first if you need to reschedule.',
                );
            }
        });
    }

    /**
     * Get the validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
        ];
    }

    /**
     * Determine the semester key for the appointment being booked.
     */
    public function semesterKey(): ?string
    {
        if (! $this->isSemesterLimitedAppointment()) {
            return null;
        }

        try {
            $scheduledAt = Carbon::parse($this->input('scheduled_at'));
        } catch (\Throwable) {
            return null;
        }

        $semester = $scheduledAt->month <= 6 ? 'S1' : 'S2';

        return sprintf('%s-%s', $scheduledAt->year, $semester);
    }

    /**
     * Determine whether the current appointment type is semester-limited.
     */
    public static function pendingGeneralLimitMessage(): string
    {
        $max = config('clinic.max_pending_general_appointments');

        return "You already have {$max} pending General appointments. Wait for the clinic to respond, or cancel one, before booking another.";
    }

    public function isSemesterLimitedAppointment(): bool
    {
        return in_array($this->input('appointment_type'), StudentAppointment::DENTAL_SERVICE_TYPES, true);
    }
}

<?php

namespace App\Http\Requests\StudentAuth;

use App\Models\Clinic;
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
            'full_name' => ['required', 'string', 'max:255'],
            'id_number' => ['required', 'integer', 'digits_between:9,10'],
            // Slot exclusivity is per branch and lives in StudentAppointment::slotIsTaken(),
            // which also accounts for slots held by an outstanding reschedule offer —
            // a plain unique rule on scheduled_at cannot see those.
            'scheduled_at' => ['required', 'date', 'after:now', function ($attribute, $value, $fail): void {
                if (StudentAppointment::slotIsTaken($value, $this->input('clinic_branch'))) {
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
     * Add semester-specific validation after the standard rules pass.
     */
    public function withValidator($validator): void
    {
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
    public function isSemesterLimitedAppointment(): bool
    {
        return in_array($this->input('appointment_type'), StudentAppointment::DENTAL_SERVICE_TYPES, true);
    }
}

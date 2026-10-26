<?php

namespace App\Http\Requests\ClinicStaff;

use Illuminate\Foundation\Http\FormRequest;

/** Confirm or dismiss one episode of a tripped outbreak-detection rule. */
class StoreOutbreakReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'symptom' => ['required', 'string', 'max:255'],
            'unit_type' => ['required', 'string', 'max:50'],
            'unit_name' => ['required', 'string', 'max:255'],
            'patient_type' => ['required', 'string', 'in:student,employee'],
            'episode_start' => ['required', 'date'],
            'episode_end' => ['nullable', 'date'],
            'decision' => ['required', 'string', 'in:confirmed,dismissed'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

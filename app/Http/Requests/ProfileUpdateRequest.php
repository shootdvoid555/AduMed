<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\PhilippineMobileNumber;
use App\Support\EmailHash;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                // email is encrypted at rest, so uniqueness checks email_hash
                // instead of a direct column match (see App\Support\EmailHash).
                function ($attribute, $value, $fail) {
                    $taken = User::where('email_hash', EmailHash::hash($value))
                        ->whereKeyNot($this->user()->id)
                        ->exists();

                    if ($taken) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:32', new PhilippineMobileNumber],
        ];
    }
}

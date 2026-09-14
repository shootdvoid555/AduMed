<?php

namespace App\Http\Requests\ClinicStaff;

use App\Rules\PhilippineMobileNumber;
use App\Support\NotificationSamples;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SendTestNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', new PhilippineMobileNumber],
            'sample' => ['required', 'string', Rule::in(array_keys(NotificationSamples::labels()))],
            // One sample per submit: on a live provider every send is a billed SMS.
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', Rule::in(['mail', 'sms'])],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $channels = (array) $this->input('channels', []);

                if (in_array('mail', $channels, true) && blank($this->input('email'))) {
                    $validator->errors()->add('email', 'Enter an email address to send over email.');
                }

                if (in_array('sms', $channels, true) && blank($this->input('phone'))) {
                    $validator->errors()->add('phone', 'Enter a mobile number to send over SMS.');
                }
            },
        ];
    }
}

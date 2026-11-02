<?php

namespace App\Http\Requests\PatientAuth;

use App\Support\Auth\LoginIpThrottle;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientLoginRequest extends FormRequest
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
            'id_number' => ['required', 'integer', 'digits_between:9,10'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * A 9-digit number is a student_number, a 10-digit number is an employee_number.
     */
    public function guardName(): string
    {
        return strlen((string) $this->input('id_number')) === 9 ? 'student' : 'employee';
    }

    /**
     * Attempt to authenticate the request's credentials against the guard
     * implied by the id_number's length.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $guard = $this->guardName();
        $credentialKey = $guard === 'student' ? 'student_number' : 'employee_number';

        // A deactivated patient fails exactly like a wrong password, so the
        // response doesn't reveal that the account exists.
        $isActive = fn ($patient) => $patient->is_active !== false;

        if (! Auth::guard($guard)->attemptWhen([$credentialKey => $this->input('id_number'), 'password' => $this->input('password')], $isActive)) {
            RateLimiter::hit($this->throttleKey());
            LoginIpThrottle::hit(LoginIpThrottle::PATIENT, (string) $this->ip());

            throw ValidationException::withMessages([
                'id_number' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $ip = (string) $this->ip();
        $accountLimited = RateLimiter::tooManyAttempts($this->throttleKey(), 5);
        $ipLimited = LoginIpThrottle::tooManyAttempts(LoginIpThrottle::PATIENT, $ip);

        if (! $accountLimited && ! $ipLimited) {
            return;
        }

        event(new Lockout($this));

        // The longer wait of whichever limits are active, so retrying when
        // told to is never refused by the other one.
        $seconds = max(
            $accountLimited ? RateLimiter::availableIn($this->throttleKey()) : 0,
            $ipLimited ? LoginIpThrottle::availableIn(LoginIpThrottle::PATIENT, $ip) : 0,
        );

        throw ValidationException::withMessages([
            'id_number' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('id_number')).'|'.$this->ip());
    }
}

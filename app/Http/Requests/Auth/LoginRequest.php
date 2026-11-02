<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\Auth\LoginIpThrottle;
use App\Support\EmailHash;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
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
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // email is encrypted at rest (non-deterministic ciphertext), so the
        // credential match goes through email_hash instead — the Eloquent
        // auth provider just does a plain `where($key, $value)` for every
        // credential key it's given, so this needs no custom provider.
        $credentials = [
            'email_hash' => EmailHash::hash($this->input('email')),
            'password' => $this->input('password'),
        ];

        // A deactivated staff member fails exactly like a wrong password, so
        // the response doesn't reveal that the account exists. Users with no
        // clinic_staff row at all are unaffected.
        $isActiveStaff = fn (User $user) => $user->clinicStaff?->is_active !== false;

        if (! Auth::attemptWhen($credentials, $isActiveStaff)) {
            RateLimiter::hit($this->throttleKey());
            LoginIpThrottle::hit(LoginIpThrottle::STAFF, (string) $this->ip());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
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
        $ipLimited = LoginIpThrottle::tooManyAttempts(LoginIpThrottle::STAFF, $ip);

        if (! $accountLimited && ! $ipLimited) {
            return;
        }

        event(new Lockout($this));

        // The longer wait of whichever limits are active, so retrying when
        // told to is never refused by the other one.
        $seconds = max(
            $accountLimited ? RateLimiter::availableIn($this->throttleKey()) : 0,
            $ipLimited ? LoginIpThrottle::availableIn(LoginIpThrottle::STAFF, $ip) : 0,
        );

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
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
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}

<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
            'nik' => ['required', 'string'],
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

        $identifier = trim((string) $this->input('nik'));
        $password = (string) $this->input('password');
        $remember = $this->boolean('remember');

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $candidates = User::whereRaw('LOWER(email) = ?', [Str::lower($identifier)])->get();
            $matched = $candidates->filter(fn (User $u) => Hash::check($password, (string) $u->password))->values();

            if ($matched->isEmpty()) {
                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    'nik' => trans('auth.failed'),
                ]);
            }

            if ($matched->count() > 1) {
                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    'nik' => 'Email ini digunakan oleh lebih dari satu akun. Silakan login menggunakan NIK Anda.',
                ]);
            }

            Auth::login($matched->first(), $remember);
        } elseif (! Auth::attempt(['nik' => $identifier, 'password' => $password], $remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'nik' => trans('auth.failed'),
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
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'nik' => trans('auth.throttle', [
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
        return Str::transliterate(Str::lower($this->string('nik')).'|'.$this->ip());
    }
}

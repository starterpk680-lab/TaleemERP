<?php

namespace App\Http\Requests\Auth;

use App\Core\Auth\AccountLock;
use App\Core\Auth\LoginGuard;
use App\Core\Auth\LoginName;
use App\Models\User;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['login.required' => 'Enter your mobile number, CNIC, email or username.'];
    }

    /**
     * Sign-in on a school's own page: find the user with $finder and sign them in. Generic error messages are
     * used on purpose so attackers cannot discover which accounts exist.
     *
     * @param  Closure(string): ?User  $finder
     */
    public function authenticateWith(Closure $finder, string $schoolCode): User
    {
        $login = trim((string) $this->input('login'));
        $user = $finder($login);
        $counted = LoginName::parse($login)->countedAs($schoolCode);
        $key = $this->throttleKey($schoolCode, $counted);
        // Locked after too many wrong passwords: refused even with the right one, until a reset.
        // Checked first so a locked person sees this, not "wait 60 seconds".
        AccountLock::ensureNotLocked($user, $counted);
        $this->ensureIsNotRateLimited($key);
        LoginGuard::check($counted, $this->ip());
        if ($user === null) {
            LoginGuard::fakeCheck((string) $this->input('password')); // same time as a wrong password
        }

        if ($user === null || ! Hash::check((string) $this->input('password'), $user->password)) {
            RateLimiter::hit($key, 60);
            LoginGuard::failed($counted, $this->ip());
            AccountLock::failed($user, $counted, $this->ip(), $this->userAgent(), 'website');
            event(new Failed('web', $user, ['login' => $login]));

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        if ($user->institution?->isClosed()) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['login' => 'This school\'s account is closed. Please contact TaleemERP support.']);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'login' => 'Your account is not active. Please contact your administrator.',
            ]);
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => (string) $this->input('password')])->saveQuietly();
        }

        Auth::guard('web')->login($user, $this->boolean('remember'));
        RateLimiter::clear($key);
        LoginGuard::succeeded($counted);
        AccountLock::succeeded($user);

        return $user;
    }

    private function ensureIsNotRateLimited(string $key): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));
        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
        ]);
    }

    private function throttleKey(string $schoolCode, string $counted): string
    {
        return Str::transliterate('tenant:'.$schoolCode.'|'.$counted.'|'.$this->ip());
    }
}

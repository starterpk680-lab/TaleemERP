<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\AccountLock;
use App\Core\Auth\LoginGuard;
use App\Core\Auth\TenantLoginResolver;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Mobile sign-in. Same accounts, same four ways to sign in, same throttling
 * and the same "account not active" rule as the website. Each phone gets its
 * own revocable token.
 *
 * The school is optional: without it, the login is looked up in every active
 * school and the password checked for each match. One match signs in; several
 * (e.g. a parent with children in two schools) answer "choose_school" with only
 * the schools where the password was right; none gives the usual "wrong login
 * or password", so nobody can learn which numbers are registered.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function login(Request $request, TenantLoginResolver $resolver): JsonResponse
    {
        $data = $request->validate([
            'school' => ['nullable', 'string', 'max:80'],
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_model' => ['nullable', 'string', 'max:100'],
            'os_version' => ['nullable', 'string', 'max:30'],
            'app_version' => ['nullable', 'string', 'max:20'],
        ], ['login.required' => 'Enter your mobile number, CNIC, username or email.']);

        if (blank($data['school'] ?? null)) {
            return $this->loginAnywhere($request, $resolver, $data);
        }
        $school = Institution::query()->where('slug', $data['school'])->where('status', Institution::STATUS_ACTIVE)->first();
        if ($school === null) {
            throw ValidationException::withMessages(['school' => 'This school was not found. Search for it again.']);
        }

        $key = Str::transliterate('api:'.$school->id.'|'.Str::lower(trim($data['login'])).'|'.$request->ip());
        $user = $resolver->find($school, $data['login']);
        AccountLock::ensureNotLocked($user, $data['login']); // before the speed limits: a locked person sees why
        $this->guardAttempts($request, $key);
        LoginGuard::check($data['login'], $request->ip());
        if ($user === null) {
            LoginGuard::fakeCheck($data['password']); // same time as a wrong password
        }
        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            LoginGuard::failed($data['login'], $request->ip());
            AccountLock::failed($user, $data['login'], $request->ip(), $request->userAgent(), 'app');
            event(new Failed('sanctum', $user, ['login' => $data['login']]));
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }
        if (! $user->isActive()) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => 'Your account is not active. Please contact your school.']);
        }
        RateLimiter::clear($key);
        LoginGuard::succeeded($data['login']);
        AccountLock::succeeded($user);

        return $this->signedIn($request, $user, $school, $data);
    }

    /** No school chosen: find the login in every active school. */
    private function loginAnywhere(Request $request, TenantLoginResolver $resolver, array $data): JsonResponse
    {
        $key = Str::transliterate('api:any|'.Str::lower(trim($data['login'])).'|'.$request->ip());
        $this->guardAttempts($request, $key);
        LoginGuard::check($data['login'], $request->ip());

        $all = $resolver->findEverywhere($data['login']);
        // The same phone/email can be in several schools: locked ones are skipped; all locked → locked message.
        $found = array_values(array_filter($all, fn (User $u) => ! $u->isLocked()));
        if ($all !== [] && $found === []) {
            AccountLock::ensureNotLocked($all[0], $data['login']);
        }
        if ($all === []) {
            AccountLock::ensureNotLocked(null, $data['login']);
            LoginGuard::fakeCheck($data['password']); // same time as a wrong password
        }
        $matches = array_values(array_filter($found, fn (User $u) => Hash::check($data['password'], $u->password)));
        if ($matches === []) {
            RateLimiter::hit($key, 60);
            LoginGuard::failed($data['login'], $request->ip());
            if ($found === []) {
                AccountLock::failed(null, $data['login'], $request->ip(), $request->userAgent(), 'app');
            }
            foreach ($found as $u) {
                AccountLock::failed($u, $data['login'], $request->ip(), $request->userAgent(), 'app');
            }
            event(new Failed('sanctum', null, ['login' => $data['login']]));
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }
        $active = array_values(array_filter($matches, fn (User $u) => $u->isActive()));
        if ($active === []) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => 'Your account is not active. Please contact your school.']);
        }
        RateLimiter::clear($key);
        LoginGuard::succeeded($data['login']);
        foreach ($matches as $u) {
            AccountLock::succeeded($u);
        }
        if (count($active) > 1) {
            $schools = Institution::query()->whereIn('id', array_map(fn (User $u) => $u->institution_id, $active))->get()->keyBy('id');

            return response()->json([
                'choose_school' => true,
                'schools' => array_map(fn (User $u) => [
                    'slug' => $schools[$u->institution_id]->slug,
                    'name' => $schools[$u->institution_id]->name,
                    'logo_url' => $schools[$u->institution_id]->logoUrl(),
                    'city' => $schools[$u->institution_id]->city ?? null,
                    'role_label' => $u->roleLabel(),
                ], $active),
            ]);
        }

        return $this->signedIn($request, $active[0], Institution::query()->findOrFail($active[0]->institution_id), $data);
    }

    private function guardAttempts(Request $request, string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout($request));
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages(['login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)])]);
        }
    }

    private function signedIn(Request $request, User $user, Institution $school, array $data): JsonResponse
    {
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $data['password']])->saveQuietly();
        }

        $token = $user->createToken(Str::limit($data['device_name'], 100, ''), ['*']);
        $token->accessToken->forceFill([
            'platform' => 'android',
            'device_model' => $data['device_model'] ?? null,
            'os_version' => $data['os_version'] ?? null,
            'app_version' => $data['app_version'] ?? null,
            'ip' => $request->ip(),
        ])->save();

        // Same sign-in bookkeeping as the website (last login, audit log, trial clock).
        event(new Login('sanctum', $user, false));

        return response()->json([
            'token' => $token->plainTextToken,
            'must_change_password' => (bool) $user->must_change_password,
            'school' => ['slug' => $school->slug, 'name' => $school->name, 'logo_url' => $school->logoUrl()],
            'user' => ['id' => $user->id, 'name' => $user->name, 'user_type' => $user->user_type, 'role_label' => $user->roleLabel()],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    /** First-time or regular password change from the app. Signs out every other device. */
    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'current_password' => [$user->must_change_password ? 'nullable' : 'required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        if (! $user->must_change_password && ! Hash::check((string) $data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not correct.']);
        }
        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a new password, different from the current one.']);
        }

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false, 'password_changed_at' => now(), 'remember_token' => Str::random(60)])->save();
        $current = $user->currentAccessToken();
        $user->tokens()->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))->delete();
        app(AuditLogger::class)->log('password_changed', $user, 'Password changed on the app', institutionId: $user->institution_id, userId: $user->id);

        return response()->json(['message' => 'Password changed. Other devices have been signed out.']);
    }
}

<?php

namespace App\Core\Auth;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks a login and password without a chosen school (website /login and the app).
 *
 * The password is checked for the person's account in every school. The caller gets only the
 * accounts where it was right, and asks "Which school?" when there are several. Everything else
 * gets the usual "wrong login or password", so nobody can learn which numbers are registered.
 *
 * A username is not personal (see LoginName). One that several schools use is never tried in all
 * of them: with the same default password two strangers would be offered each other's school, and
 * one could lock the other's account. The person adds the school's code instead: "0001@al-noor".
 */
class AnySchoolSignIn
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private TenantLoginResolver $resolver) {}

    /**
     * @param  'website'|'app'  $via
     * @return non-empty-list<User>
     */
    public function attempt(string $login, string $password, Request $request, string $via): array
    {
        $website = $via === 'website';
        $name = LoginName::parse($login);
        $all = $this->accounts($login, $website);

        $counted = $name->countedAs($name->isUsername() && count($all) === 1 ? $all[0]->institution?->slug : null);
        $key = Str::transliterate($via.':any|'.$counted.'|'.$request->ip());

        // The same number can be in several schools: locked accounts are skipped; all locked: say so.
        // Before the speed limits, so a locked person sees this and not "wait 60 seconds".
        $open = array_values(array_filter($all, fn (User $u) => ! $u->isLocked()));
        if ($open === []) {
            AccountLock::ensureNotLocked($all[0] ?? null, $counted);
        }
        $this->guardAttempts($request, $key);
        LoginGuard::check($counted, $request->ip());
        if ($all === []) {
            LoginGuard::fakeCheck($password); // same time as a wrong password
        }

        $matches = array_values(array_filter($open, fn (User $u) => Hash::check($password, $u->password)));
        if ($matches === []) {
            RateLimiter::hit($key, 60);
            LoginGuard::failed($counted, $request->ip());
            foreach ($open ?: [null] as $u) {
                AccountLock::failed($u, $counted, $request->ip(), $request->userAgent(), $via);
            }
            event(new Failed($website ? 'web' : 'sanctum', count($open) === 1 ? $open[0] : null, ['login' => $login]));

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        $usable = array_values(array_filter($matches, fn (User $u) => ! $u->institution?->isClosed()));
        if ($usable === []) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => 'This school\'s account is closed. Please contact TaleemERP support.']);
        }
        $usable = array_values(array_filter($usable, fn (User $u) => $u->isActive()));
        if ($usable === []) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => $website ? 'Your account is not active. Please contact your administrator.' : 'Your account is not active. Please contact your school.']);
        }

        RateLimiter::clear($key);
        LoginGuard::succeeded($counted);
        foreach ($matches as $u) {
            AccountLock::succeeded($u);
            if (Hash::needsRehash($u->password)) {
                $u->forceFill(['password' => $password])->saveQuietly();
            }
        }

        return $usable;
    }

    /**
     * Whom this login can mean. Says so when a school code is wrong or a username needs one.
     *
     * @return list<User>
     */
    public function accounts(string $login, bool $website): array
    {
        $name = LoginName::parse($login);
        // On the website a suspended school's people still get in and see why; the app knows active schools only.
        $statuses = $website ? [Institution::STATUS_ACTIVE, Institution::STATUS_SUSPENDED, Institution::STATUS_CLOSED] : [Institution::STATUS_ACTIVE];
        if ($name->schoolCode !== null && ! Institution::query()->where('slug', $name->schoolCode)->whereIn('status', $statuses)->exists()) {
            throw ValidationException::withMessages(['login' => "No school uses the code “{$name->schoolCode}”. Check what you typed after the @."]);
        }

        $all = $this->resolver->findEverywhere($login, $statuses);
        if ($name->isUsername() && count($all) > 1) {
            $all = array_values(array_filter($all, fn (User $u) => ! $u->institution?->isClosed())) ?: [$all[0]];
            if (count($all) > 1) {
                // No password was checked, so nothing is counted against anyone.
                throw ValidationException::withMessages(['login' => "More than one school uses this username. Add your school's code after it, like {$name->value}@school-code. The code is in the sign-in link your school gave you, after /app/."]);
            }
        }
        // Super Admin: website only, by email only.
        if ($website && $all === [] && $name->kind === LoginName::EMAIL && $name->schoolCode === null) {
            $all = User::query()->with('institution')->whereNull('institution_id')->where('email', strtolower($name->value))->get()->all();
        }

        return $all;
    }

    private function guardAttempts(Request $request, string $key): void
    {
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout($request));
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages(['login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)])]);
        }
    }
}

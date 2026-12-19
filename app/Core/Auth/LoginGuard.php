<?php

namespace App\Core\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Extra protection shared by every sign-in (website and app), on top of the
 * 5-tries-per-login-per-address limit:
 *  - one network address may fail at most 100 times (school offices and mobile networks share addresses) in 15 minutes, whatever names it tries
 *    (stops "password spraying": one common password against many usernames);
 *  - one login may fail at most 15 times in 15 minutes from all addresses together
 *    (stops guessing one account from many addresses);
 *  - a login that does not exist costs the same time as a wrong password, so response
 *    times do not reveal which accounts exist.
 */
class LoginGuard
{
    public const PER_IP = 100;

    public const PER_ACCOUNT = 15;

    public const WINDOW = 900;

    private static ?string $dummy = null;

    /** Refuse when this address or this login has failed too often lately. */
    public static function check(string $login, ?string $ip): void
    {
        foreach ([self::ipKey($ip) => self::PER_IP, self::accountKey($login) => self::PER_ACCOUNT] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'login' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
                ]);
            }
        }
    }

    public static function failed(string $login, ?string $ip): void
    {
        RateLimiter::hit(self::ipKey($ip), self::WINDOW);
        RateLimiter::hit(self::accountKey($login), self::WINDOW);
    }

    /** Successful sign-in: the account's counter starts again (the address keeps its count). */
    public static function succeeded(string $login): void
    {
        RateLimiter::clear(self::accountKey($login));
    }

    /** Spend the same time as a real password check when the login was not found. */
    public static function fakeCheck(string $password): void
    {
        // Made once and kept, so it costs one normal password check (same strength as real passwords).
        self::$dummy ??= Cache::rememberForever('login:decoy-hash', fn () => Hash::make(Str::random(40)));
        Hash::check($password, self::$dummy);
    }

    private static function ipKey(?string $ip): string
    {
        return 'login-ip|'.($ip ?? 'none');
    }

    private static function accountKey(string $login): string
    {
        return 'login-acct|'.Str::transliterate(Str::lower(trim($login)));
    }
}

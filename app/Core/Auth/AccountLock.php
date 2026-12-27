<?php

namespace App\Core\Auth;

use App\Core\Audit\AuditLogger;
use App\Core\Settings\PlatformSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use App\Notifications\LoginAlert;
use App\Notifications\SecurityAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Locks an account after repeated wrong passwords, on the website and in the app.
 *
 *  - Wrong passwords are counted per account (in the database, so clearing the cache
 *    or switching network does not reset them). Tries older than 24 hours are forgotten,
 *    and a successful sign-in starts again from zero.
 *  - 3rd wrong try: an alert email to the person (if they have an email) and to the
 *    platform's security address.
 *  - 5th wrong try: the account is locked. Even the right password is refused until the
 *    password is reset: "Forgot password", the school (principal/owner), or Super Admin.
 *    The school's principals get a bell notice so they can reset it.
 *  - Each try records time, network and device, and the alerts say what the pattern
 *    looks like (one person forgetting vs. an automated tool).
 *  - Logins that do not exist also "lock" after 5 tries (same message), so the lock
 *    message never reveals which accounts exist.
 *
 * Everything is decided on the server; nothing in the browser (developer tools) can skip it.
 * This works together with LoginGuard (per-address and per-login speed limits).
 */
class AccountLock
{
    public const WARN_AT = 3;

    public const LOCK_AT = 5;

    public const WINDOW_HOURS = 24;

    /** Most super-admin alert emails per hour; then one "many alerts" email, then quiet. */
    public const ALERT_EMAILS_PER_HOUR = 30;

    private const LOG_KEEP = 10;

    public static function message(): string
    {
        return 'This account is locked after too many wrong passwords. Use “Forgot password” to set a new one, or ask your school to reset it.';
    }

    /** Throws the locked message for a locked account (or an unknown login tried too often). */
    public static function ensureNotLocked(?User $user, string $login): void
    {
        $locked = $user !== null ? $user->isLocked() : (int) Cache::get(self::ghostKey($login), 0) >= self::LOCK_AT;
        if ($locked) {
            throw ValidationException::withMessages(['login' => self::message()]);
        }
    }

    /** A wrong password (or unknown login). $via: "website" or "app". */
    public static function failed(?User $user, string $login, ?string $ip, ?string $agent, string $via): void
    {
        if ($user === null) {
            $key = self::ghostKey($login);
            Cache::add($key, 0, now()->addHours(self::WINDOW_HOURS));
            Cache::increment($key);

            return;
        }

        $entry = ['at' => now()->toIso8601String(), 'ip' => $ip, 'device' => self::device($agent), 'via' => $via];
        $count = DB::transaction(function () use ($user, $entry) {
            /** @var User $fresh */
            $fresh = User::query()->whereKey($user->id)->lockForUpdate()->first(['id', 'failed_logins', 'failed_login_log', 'locked_at']);
            $since = now()->subHours(self::WINDOW_HOURS);
            // Only tries in the last 24 hours count (someone who forgets now and then is not locked).
            $log = array_values(array_filter($fresh->failed_login_log ?? [], fn ($e) => isset($e['at']) && now()->parse($e['at'])->gte($since)));
            $log[] = $entry;
            $log = array_slice($log, -self::LOG_KEEP);
            $count = min(255, count($log));
            $values = ['failed_logins' => $count, 'failed_login_log' => json_encode($log)];
            if ($count >= self::LOCK_AT && $fresh->locked_at === null) {
                $values['locked_at'] = now();
            }
            DB::table('users')->where('id', $user->id)->update($values);

            return $count;
        });
        $user->refresh();

        try {
            if ($count === self::WARN_AT) {
                self::alert($user, 'warning');
            } elseif ($count === self::LOCK_AT) {
                app(AuditLogger::class)->log('account_locked', $user, "Account locked after {$count} wrong passwords. ".self::assess($user->failed_login_log ?? [])['summary'], institutionId: $user->institution_id, userId: null);
                self::alert($user, 'locked');
                self::tellSchool($user);
            }
        } catch (Throwable $e) {
            Log::warning('Login alert could not be sent: '.$e->getMessage()); // never block the sign-in answer
        }
    }

    /** Right password: the count starts again. */
    public static function succeeded(User $user): void
    {
        if ($user->failed_logins > 0 || $user->failed_login_log !== null) {
            DB::table('users')->where('id', $user->id)->update(['failed_logins' => 0, 'failed_login_log' => null]);
        }
    }

    /** Password reset (any way) or Super Admin "Unlock". */
    public static function unlock(User $user): void
    {
        if ($user->locked_at !== null || $user->failed_logins > 0) {
            DB::table('users')->where('id', $user->id)->update(['locked_at' => null, 'failed_logins' => 0, 'failed_login_log' => null]);
            $user->forceFill(['locked_at' => null, 'failed_logins' => 0, 'failed_login_log' => null]);
            // The 15-minute limit too, whichever way the person signs in.
            foreach (array_filter([$user->email, $user->phone, $user->username]) as $login) {
                LoginGuard::succeeded(LoginName::parse($login)->countedAs($user->institution?->slug));
            }
        }
    }

    /**
     * What the tries look like.
     *
     * @param  list<array{at?: string, ip?: string|null, device?: string, via?: string}>  $log
     * @return array{level: 'attack'|'suspicious'|'forgot', summary: string, networks: int, seconds: int}
     */
    public static function assess(array $log): array
    {
        $count = count($log);
        $networks = count(array_unique(array_filter(array_map(fn ($e) => $e['ip'] ?? null, $log))));
        $times = array_map(fn ($e) => now()->parse($e['at'] ?? now())->getTimestamp(), $log);
        $seconds = $count > 1 ? max($times) - min($times) : 0;
        $tools = count(array_filter($log, fn ($e) => ($e['device'] ?? '') === self::TOOL));
        $span = $seconds < 120 ? "{$seconds} seconds" : (round($seconds / 60).' minutes');

        if ($tools > 0) {
            return ['level' => 'attack', 'summary' => "{$tools} of {$count} tries came from a script or hacking tool, not a browser or the app. This is an automated attack.", 'networks' => $networks, 'seconds' => $seconds];
        }
        if ($networks >= 3) {
            return ['level' => 'attack', 'summary' => "{$count} tries from {$networks} different networks within {$span}. This looks like an automated attack.", 'networks' => $networks, 'seconds' => $seconds];
        }
        if ($count >= 3 && $seconds < 4 * ($count - 1)) {
            return ['level' => 'suspicious', 'summary' => "{$count} tries in {$span}: faster than a person types. Possibly an automated tool.", 'networks' => $networks, 'seconds' => $seconds];
        }

        return ['level' => 'forgot', 'summary' => "{$count} tries over {$span} from ".($networks <= 1 ? 'one network' : "{$networks} networks").'. Most likely the person forgot the password.', 'networks' => $networks, 'seconds' => $seconds];
    }

    public const TOOL = 'Script or tool';

    /** A short, readable device name from the browser's user agent. */
    public static function device(?string $agent): string
    {
        $a = (string) $agent;
        if ($a === '' || preg_match('/curl|wget|python|httpie|go-http|java\/|libwww|hydra|nikto|sqlmap|postman|insomnia|axios|node-fetch|perl|ruby|powershell|scrapy|headless/i', $a)) {
            return self::TOOL;
        }
        if (stripos($a, 'TaleemERP') !== false || stripos($a, 'okhttp') !== false) {
            return 'TaleemERP app';
        }
        $os = match (true) {
            str_contains($a, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad/', $a) => 'iPhone',
            str_contains($a, 'Windows') => 'Windows',
            str_contains($a, 'Mac OS') => 'Mac',
            str_contains($a, 'Linux') => 'Linux',
            default => 'Unknown device',
        };
        $browser = match (true) {
            str_contains($a, 'Edg/') => 'Edge',
            str_contains($a, 'OPR/') || str_contains($a, 'Opera') => 'Opera',
            str_contains($a, 'Firefox/') => 'Firefox',
            str_contains($a, 'Chrome/') => 'Chrome',
            str_contains($a, 'Safari/') => 'Safari',
            default => 'browser',
        };

        return "{$browser} on {$os}";
    }

    /** Where Super Admin alerts go: Settings → Security → Alert email, else every super admin. @return list<string> */
    public static function alertRecipients(): array
    {
        $set = trim((string) app(PlatformSettings::class)->get('security.alert_email', ''));
        if ($set !== '') {
            return [$set];
        }

        return User::query()->where('user_type', User::TYPE_SUPER_ADMIN)->where('status', User::STATUS_ACTIVE)->whereNotNull('email')->pluck('email')->all();
    }

    private static function alert(User $user, string $stage): void
    {
        if ($user->email) {
            $user->notify(new LoginAlert($stage));
        }

        // Super Admin: capped per hour so an attack on many accounts cannot flood the inbox.
        $hourKey = 'security-alerts:'.now()->format('YmdH');
        Cache::add($hourKey, 0, now()->addHours(2));
        $sent = (int) Cache::increment($hourKey);
        if ($sent > self::ALERT_EMAILS_PER_HOUR + 1) {
            return;
        }
        $recipients = self::alertRecipients();
        if ($recipients !== []) {
            Notification::route('mail', $recipients)->notify(new SecurityAlert($user->id, $stage, $sent === self::ALERT_EMAILS_PER_HOUR + 1));
        }
    }

    /** Bell notice to the school's owner and everyone who may reset passwords. */
    private static function tellSchool(User $user): void
    {
        $school = $user->institution_id ? Institution::query()->find($user->institution_id) : null;
        if ($school === null) {
            return;
        }
        $portal = in_array($user->user_type, [User::TYPE_STUDENT, User::TYPE_PARENT], true);
        // Roles belong to the school, so work out who may reset passwords inside it.
        app(TenantContext::class)->runAs($school, function () use ($school, $user, $portal) {
            $ids = User::query()->where('institution_id', $school->id)->where('status', User::STATUS_ACTIVE)->whereKeyNot($user->id)
                ->whereIn('user_type', [User::TYPE_STAFF, User::TYPE_TEACHER])->get()
                ->filter(fn (User $u) => $u->is_owner || array_intersect(['users.reset_password', 'users.edit'], array_keys(array_filter($u->effectivePermissions()))) !== [])
                ->pluck('id');
            if ($ids->isNotEmpty()) {
                app(NotificationService::class)->notify(
                    $ids,
                    'security',
                    "{$user->name}'s account is locked",
                    'Locked after '.self::LOCK_AT.' wrong passwords. Reset the password to unlock it'.($portal ? ' (student page → Reset password).' : ' (User accounts → Reset password).'),
                    "/app/{$school->slug}/".($portal ? 'students' : 'users'),
                );
            }
        });
    }

    private static function ghostKey(string $login): string
    {
        return 'login-ghost|'.Str::transliterate(Str::lower(trim($login)));
    }
}

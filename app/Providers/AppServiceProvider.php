<?php

namespace App\Providers;

use App\Core\Audit\AuditLogger;
use App\Core\Cache\DataVersion;
use App\Core\Mail\EmailTemplates;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Communication\SmsPhoneWaker;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant/branch context per request (scoped = reset between requests & jobs).
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(BranchContext::class);
        // Remembers which SMS phones were already woken in this request.
        $this->app->scoped(SmsPhoneWaker::class);
        // School data version: changes on any write, so remembered app screens are never stale.
        $this->app->scoped(DataVersion::class);
    }

    /**
     * One official address for search engines: every link the site makes (canonical, sitemap,
     * structured data, share links) uses APP_URL, never the address a visitor happened to type
     * (www., http://, the old domain). Otherwise Google sees "copies" and may pick the wrong one.
     */
    public static function pinRootUrl(): void
    {
        $base = rtrim((string) config('app.url'), '/');
        if (! str_starts_with($base, 'http')) {
            return;
        }
        URL::forceRootUrl($base);
        if (str_starts_with($base, 'https://')) {
            URL::forceScheme('https');
        }
    }

    public function boot(): void
    {
        DB::listen(fn (QueryExecuted $e) => app(DataVersion::class)->observe($e));
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands($this->app->isProduction());
        if ($this->app->isProduction()) {
            self::pinRootUrl();
        }

        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8));

        // Permission names (e.g. "students.view") work with Gate/can()/@can.
        Gate::before(function (User $user, string $ability) {
            return str_contains($ability, '.') && $user->hasPermission($ability) ? true : null;
        });

        // Queued jobs never inherit a tenant from a previous job.
        Queue::before(fn () => app(TenantContext::class)->reset());

        $this->configureRateLimiting();
        $this->configureAuthEvents();

        ResetPassword::createUrlUsing(fn (User $user, string $token) => route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        // Same branded design as every other email (Super Admin → Emails).
        ResetPassword::toMailUsing(fn (User $user, string $token) => app(EmailTemplates::class)->make('password_reset', EmailTemplates::passwordReset(
            $user->name, route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]), (int) config('auth.passwords.users.expire', 60),
        )));
        VerifyEmail::toMailUsing(fn (User $user, string $url) => app(EmailTemplates::class)->make('verify_email', EmailTemplates::verifyEmail(
            $user->name, $url, (int) config('auth.verification.expire', 60),
        )));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('public-forms', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        // Mobile API: per signed-in user (falls back to IP).
        RateLimiter::for('mobile', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ? 'u'.$request->user()->id : $request->ip()));

        RateLimiter::for('password-email', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perHour(10)->by(strtolower(trim((string) ($request->input('login') ?? $request->input('email'))))),
        ]);
    }

    private function configureAuthEvents(): void
    {
        Event::listen(Login::class, function (Login $event) {
            /** @var User $user */
            $user = $event->user;
            // A Super Admin "viewing as" the owner is not the owner signing in.
            if (! (session()->isStarted() && session()->has('impersonator_id'))) {
                $firstSignIn = $user->last_login_at === null;
                $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
                if ($firstSignIn && $user->is_owner && $user->institution) {
                    app(SubscriptionService::class)->startTrialClock($user->institution, $user);
                }
            }
            app(AuditLogger::class)->log('login', $user, 'Signed in', institutionId: $user->institution_id, userId: $user->id);
        });

        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('logout', $event->user, 'Signed out', institutionId: $event->user->institution_id, userId: $event->user->id);
            }
        });

        Event::listen(Failed::class, function (Failed $event) {
            $user = $event->user instanceof User ? $event->user : null;
            app(AuditLogger::class)->log('login_failed', $user, 'Failed sign-in attempt', institutionId: $user?->institution_id, userId: $user?->id);
        });

        Event::listen(Lockout::class, function () {
            app(AuditLogger::class)->log('login_lockout', null, 'Too many sign-in attempts from '.request()->ip());
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event) {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log('password_reset', $event->user, 'Password reset by email link', institutionId: $event->user->institution_id, userId: $event->user->id);
            }
        });
    }
}

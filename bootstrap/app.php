<?php

use App\Core\Monitoring\WarmUp;
use App\Core\Subscription\SubscriptionGate;
use App\Core\Tenancy\Middleware\ResetTenantContext;
use App\Core\Tenancy\Middleware\ResolveBranch;
use App\Core\Tenancy\Middleware\ResolveTenant;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Public\MailTrackController;
use App\Http\Controllers\SmsWebhookController;
use App\Http\Controllers\Tenant\Extras\EventController;
use App\Http\Middleware\Api\ApiSubscription;
use App\Http\Middleware\Api\ApiTenant;
use App\Http\Middleware\Api\GatewayPhone;
use App\Http\Middleware\Api\Idempotent;
use App\Http\Middleware\ChatEnabled;
use App\Http\Middleware\EnsureEmailIsVerifiedWhenRequired;
use App\Http\Middleware\EnsurePasswordIsFresh;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MovedDomain;
use App\Http\Middleware\RecordSlowRequests;
use App\Http\Middleware\RememberApiResponses;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', 'auth', 'active', 'password.fresh', 'platform'])
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Marketing emails: open pixel and tracked website link. Outside the web group:
            // no session, no cookies, nothing learned from an unknown token.
            Route::middleware('throttle:120,1')->group(function (): void {
                Route::get('/m/o/{token}.gif', [MailTrackController::class, 'open'])->where('token', '[A-Za-z0-9]{1,64}')->name('marketing.open');
                Route::get('/m/c/{token}', [MailTrackController::class, 'click'])->where('token', '[A-Za-z0-9]{1,64}')->name('marketing.click');
            });

            // Keeps the site quick after quiet periods (no session, no login): scheduler + open pages call it.
            Route::get('warm', WarmUp::class)->middleware('throttle:120,1')->name('warm');

            // Gateway delivery reports: no session, no CSRF; secret token in the URL.
            Route::post('webhooks/sms/{provider}/{token}', SmsWebhookController::class)
                ->middleware('throttle:300,1')
                ->where(['provider' => '[0-9a-f-]{36}', 'token' => '[A-Za-z0-9]{48}'])
                ->name('webhooks.sms');

            // Private iCal feed of school events and exam days (token in the URL).
            Route::get('calendar/{institution}/{token}.ics', [EventController::class, 'feed'])
                ->middleware('throttle:60,1')
                ->where(['institution' => '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]', 'token' => '[a-f0-9]{40}'])
                ->name('calendar.feed');

            Route::middleware(['web'])
                ->prefix('app/{institution}')
                ->where(['institution' => '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]'])
                ->name('tenant.')
                ->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A fresh tenant context for every request, even in long-lived workers.
        $middleware->prepend(ResetTenantContext::class);
        // Answer only to our own domain (and its subdomains), so a forged Host header can never put
        // another website's address into password-reset links. Off for local work and tests.
        $middleware->trustHosts(at: fn () => array_values(array_filter(array_map(fn ($u) => parse_url((string) $u, PHP_URL_HOST), [config('app.url'), ...config('app.old_urls', [])]))), subdomains: true);
        // After a domain move: old-address pages go to the new one; apps are told the new address.
        $middleware->prepend(MovedDomain::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        // Gmail/Yahoo one-click unsubscribe posts without a session; the long random token is the proof.
        $middleware->validateCsrfTokens(except: ['unsubscribe/*']);

        $middleware->web(append: [
            RecordSlowRequests::class,
            SecurityHeaders::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Mobile API: JSON only, same security headers and slow-request monitor.
        $middleware->api(prepend: [RecordSlowRequests::class, SecurityHeaders::class]);

        $middleware->alias([
            'api.tenant' => ApiTenant::class,
            'api.subscription' => ApiSubscription::class,
            'api.idempotent' => Idempotent::class,
            'api.gateway' => GatewayPhone::class,
            'chat.on' => ChatEnabled::class,
            'api.remember' => RememberApiResponses::class,
            'active' => EnsureUserIsActive::class,
            'platform' => EnsurePlatformAdmin::class,
            'tenant' => ResolveTenant::class,
            'branch' => ResolveBranch::class,
            'subscription' => SubscriptionGate::class,
            'permission' => RequirePermission::class,
            'module' => RequireModule::class,
            'password.fresh' => EnsurePasswordIsFresh::class,
            'verified.required' => EnsureEmailIsVerifiedWhenRequired::class,
        ]);

        // The tenant middleware must run before authentication (so guests are
        // sent to the right school's login page) and before route-model
        // binding (so bound models are resolved through the tenant scope).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );

        // The active branch must be known before route-model binding too, so
        // branch-level records from another branch resolve to 404.
        $middleware->appendToPriorityList(
            after: AuthenticatesRequests::class,
            append: ResolveBranch::class,
        );

        // Mobile API: the school (from the token) must be set before
        // route-model binding, so another school's records resolve to 404.
        $middleware->appendToPriorityList(
            after: AuthenticatesRequests::class,
            append: ApiTenant::class,
        );

        $middleware->redirectGuestsTo(function (Request $request) {
            $tenant = app(TenantContext::class)->get();

            return $tenant
                ? route('tenant.login', ['institution' => $tenant->slug])
                : route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        // Render friendly Inertia error pages instead of raw framework pages.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $handled = [403, 404, 419, 423, 429, 500, 503];

            if (! in_array($status, $handled, true)) {
                return $response;
            }

            if ($status === 419) {
                return back()->with('toast', [
                    'type' => 'warning',
                    'message' => 'Your session expired. Please try again.',
                ]);
            }

            if (app()->hasDebugModeEnabled() && $status === 500) {
                return $response;
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return $response;
            }

            return Inertia::render('error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();

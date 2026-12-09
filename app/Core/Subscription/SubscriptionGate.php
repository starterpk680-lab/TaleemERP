<?php

namespace App\Core\Subscription;

use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the subscription lifecycle on every institution request.
 *
 *  trial / active → full access (banner from 7 days before expiry)
 *  grace          → read everything; changes blocked except renewal actions
 *  locked         → only billing / renewal pages
 *  suspended      → only billing / renewal pages, with the reason
 *
 * Data is never deleted because of an expired subscription.
 */
class SubscriptionGate
{
    /** Routes allowed when writing is blocked or access is locked. */
    private const RENEWAL_ROUTES = ['tenant.billing', 'tenant.billing.*'];

    /** POST routes that change no data, so they stay usable in read-only mode. */
    private const READ_ONLY_SAFE_ROUTES = ['tenant.branch.switch'];

    public function __construct(private TenantContext $tenant, private SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $institution = $this->tenant->require();
        $state = $this->subscriptions->stateFor($institution);

        Inertia::share('subscription', fn () => $state->toArray());

        $renewal = $request->routeIs(...self::RENEWAL_ROUTES);

        if ($state->isBlocked() && ! $renewal) {
            if ($request->user()?->hasPermission('billing.view')) {
                return redirect()->route('tenant.billing');
            }

            return Inertia::render('tenant/suspended', [
                'reason' => $state->suspendedReason,
                'status' => $state->status,
            ])->toResponse($request)->setStatusCode(423);
        }

        if (! $state->canWrite() && ! $request->isMethodSafe() && ! $renewal && ! $request->routeIs(...self::READ_ONLY_SAFE_ROUTES)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(423, (new ReadOnlyException)->getMessage());
            }

            return back(303)->with('toast', ['type' => 'error', 'message' => (new ReadOnlyException)->getMessage()]);
        }

        return $next($request);
    }
}

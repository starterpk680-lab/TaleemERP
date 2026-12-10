<?php

namespace App\Http\Middleware\Api;

use App\Core\Subscription\ReadOnlyException;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Same rules as the website's subscription gate, answered in JSON:
 * a locked or suspended school gets 423, and a school in its grace period
 * can read but not change anything.
 */
class ApiSubscription
{
    public function __construct(private TenantContext $tenant, private SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $state = $this->subscriptions->stateFor($this->tenant->require());

        if ($state->isBlocked()) {
            return response()->json([
                'message' => $state->suspendedReason ?: 'This school’s subscription has ended. The school owner can renew it on the TaleemERP website.',
                'code' => 'subscription_blocked',
                'subscription' => $state->toArray(),
            ], 423);
        }
        if (! $state->canWrite() && ! $request->isMethodSafe()) {
            return response()->json(['message' => (new ReadOnlyException)->getMessage(), 'code' => 'read_only', 'subscription' => $state->toArray()], 423);
        }

        return $next($request);
    }
}

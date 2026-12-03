<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionLifecycleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSubscriptionAccess
{
    public function __construct(private readonly SubscriptionLifecycleService $lifecycle)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $institution = app()->bound('current_institution') ? app('current_institution') : null;

        if (!$institution) {
            return response()->json(['message' => 'Tenant context missing.'], 400);
        }

        if ($institution->status === 'suspended') {
            return response()->json([
                'code' => 'INSTITUTION_SUSPENDED',
                'message' => 'Your institution account is suspended. Please contact support.',
            ], 403);
        }

        $subscription = $institution->subscription;
        if (!$subscription) {
            return response()->json([
                'code' => 'NO_ACTIVE_SUBSCRIPTION',
                'message' => 'No subscription found for this institution.',
            ], 403);
        }

        $subscription = $this->lifecycle->syncStatus($subscription);

        if ($subscription->status === 'suspended') {
            return response()->json([
                'code' => 'SUBSCRIPTION_SUSPENDED',
                'message' => 'Subscription suspended. Please contact support.',
            ], 403);
        }

        $isWriteMethod = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $isRenewalPaymentRoute = $request->is('api/v1/app/*/subscription/payments');

        if ($subscription->status === 'read_only' && $isWriteMethod && !$isRenewalPaymentRoute) {
            return response()->json([
                'code' => 'SUBSCRIPTION_READ_ONLY',
                'message' => 'Your trial/subscription and 3-day grace period have expired. Account is in read-only mode. Please submit a renewal payment to restore write access.',
            ], 403);
        }

        return $next($request);
    }
}

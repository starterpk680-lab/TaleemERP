<?php

namespace App\Core\Subscription;

use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks institution operations when the institution may not operate.
 *
 * Phase 1: honours the institution status set by Super Admin (suspended /
 * closed). Phase 2 adds the date-based subscription states (trial, expiring,
 * grace = read-only, locked) on top of this same middleware.
 */
class SubscriptionGate
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $institution = $this->tenant->require();

        if (! $institution->isActive()) {
            return Inertia::render('tenant/suspended', [
                'reason' => $institution->suspended_reason,
                'status' => $institution->status,
            ])->toResponse($request)->setStatusCode(423);
        }

        return $next($request);
    }
}

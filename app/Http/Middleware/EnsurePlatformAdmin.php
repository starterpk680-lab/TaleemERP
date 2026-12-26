<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Super Admin area only. Enters platform mode (may see all tenants). */
class EnsurePlatformAdmin
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->isSuperAdmin(), 404);

        $this->tenant->forget();
        $this->tenant->enterPlatformMode();

        return $next($request);
    }
}

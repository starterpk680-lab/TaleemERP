<?php

namespace App\Http\Middleware\Api;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile API: the school always comes from the signed-in user's token, never
 * from the request. Picks the active branch (optional X-Branch-Id header,
 * only if the user can access it) and records which device was last used.
 */
class ApiTenant
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $institution = $user?->institution;

        if ($user === null || $institution === null || $user->isSuperAdmin()) {
            return response()->json(['message' => 'This account cannot use the school app.', 'code' => 'not_school_account'], 403);
        }
        if (! $user->isActive()) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'Your account is not active. Please contact your school.', 'code' => 'account_inactive'], 401);
        }
        if ($institution->trashed()) {
            return response()->json(['message' => 'This school is no longer available.', 'code' => 'school_closed'], 403);
        }

        $this->tenant->set($institution);

        $accessible = $user->accessibleBranches()->get(['id', 'name', 'code', 'is_main']);
        $wanted = (int) $request->header('X-Branch-Id', 0);
        $active = ($wanted ? $accessible->firstWhere('id', $wanted) : null)
            ?? $accessible->firstWhere('is_main', true)
            ?? $accessible->first();
        $this->branch->set($active);
        $request->attributes->set('api.branches', $accessible);

        return $next($request);
    }
}

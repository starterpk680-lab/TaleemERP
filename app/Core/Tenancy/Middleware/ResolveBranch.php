<?php

namespace App\Core\Tenancy\Middleware;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ResolveBranch
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $institution = $this->tenant->require();

        if ($user === null) {
            return $next($request);
        }

        $accessible = $user->accessibleBranches()->get(['id', 'name', 'code', 'is_main']);
        $sessionKey = 'active_branch.'.$institution->getKey();
        $selectedId = (int) $request->session()->get($sessionKey, $user->preferences['last_branch'] ?? 0);

        $active = $accessible->firstWhere('id', $selectedId)
            ?? $accessible->firstWhere('is_main', true)
            ?? $accessible->first();

        if ($active !== null && $active->id !== $request->session()->get($sessionKey)) {
            $request->session()->put($sessionKey, $active->id);
        }

        $this->branch->set($active);

        Inertia::share('branches', fn () => [
            'active_id' => $active?->id,
            'items' => $accessible->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'is_main' => (bool) $b->is_main,
            ])->values(),
        ]);

        return $next($request);
    }
}

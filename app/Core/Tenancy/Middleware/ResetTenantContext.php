<?php

namespace App\Core\Tenancy\Middleware;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResetTenantContext
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenant->reset();
        $this->branch->set(null);

        return $next($request);
    }
}

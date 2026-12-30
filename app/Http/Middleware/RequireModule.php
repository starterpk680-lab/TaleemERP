<?php

namespace App\Http\Middleware;

use App\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('module:fees'). Blocks modules not in the institution's plan. */
class RequireModule
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->tenant->require()->hasModule($module), 403, 'This module is not included in your plan.');

        return $next($request);
    }
}

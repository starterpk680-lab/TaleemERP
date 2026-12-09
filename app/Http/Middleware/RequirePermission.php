<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('permission:students.view') or 'permission:fees.collect|fees.view'
 * (pipe = any of). Always enforced on the server, regardless of what the UI shows.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();

        abort_if($user === null, 403);
        abort_unless($user->hasAnyPermission(explode('|', $permissions)), 403, 'You do not have permission to do this.');

        return $next($request);
    }
}

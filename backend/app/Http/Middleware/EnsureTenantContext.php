<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $slug = $request->route('slug');

        if (!$user || !$slug) {
            return response()->json(['message' => 'Unauthorized tenant access.'], 401);
        }

        $institution = Institution::where('slug', $slug)->first();

        if (!$institution) {
            return response()->json(['message' => 'Institution not found.'], 404);
        }

        if (!$user->is_super_admin && (int) $user->institution_id !== (int) $institution->id) {
            return response()->json(['message' => 'Forbidden: Cross-tenant access denied.'], 403);
        }

        app()->instance('current_institution_id', $institution->id);
        app()->instance('current_institution', $institution);

        return $next($request);
    }
}

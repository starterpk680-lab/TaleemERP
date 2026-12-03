<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBranchContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $branchId = $request->header('X-Branch-Id');
        $institutionId = app()->bound('current_institution_id') ? app('current_institution_id') : null;

        if ($branchId && $institutionId) {
            $branch = Branch::where('id', (int) $branchId)
                ->where('institution_id', $institutionId)
                ->first();

            if (!$branch) {
                return response()->json(['message' => 'Invalid branch for this institution.'], 403);
            }

            app()->instance('current_branch_id', $branch->id);
        } else {
            app()->instance('current_branch_id', null);
        }

        return $next($request);
    }
}

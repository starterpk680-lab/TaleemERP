<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchSwitchController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer']]);

        // Only branches this user may access in THIS institution.
        $branch = $request->user()->accessibleBranches()->whereKey($data['branch_id'])->first();
        abort_if($branch === null, 404);

        $request->session()->put('active_branch.'.$tenant->require()->id, $branch->id);
        $request->user()->rememberBranch($branch->id);
        $this->toast("Switched to {$branch->name}.");

        return back();
    }
}

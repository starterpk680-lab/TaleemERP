<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Branch details. New branches are created only by Super Admin (plan limit). */
class BranchController extends Controller
{
    public function index(Request $request, PlanLimits $limits, TenantContext $tenant): Response
    {
        $user = $request->user();
        $ids = $user->accessibleBranches()->pluck('id');

        return Inertia::render('tenant/branches', [
            'campuses' => Branch::query()->whereIn('id', $ids)->orderByDesc('is_main')->orderBy('name')->get()
                ->map(fn (Branch $b) => [...$b->only(['id', 'name', 'code', 'address', 'is_main', 'status']), 'phone' => PhoneNumber::display($b->phone)]),
            'limit' => $limits->usage($tenant->require())['branches'],
            'canEdit' => $user->hasPermission('branches.edit'),
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($request->user()->accessibleBranches()->whereKey($branch->id)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'address' => ['nullable', 'string', 'max:500'],
        ]);
        $branch->update([...$data, 'phone' => PhoneNumber::normalize($data['phone'] ?? null)]);
        $this->toast('Branch saved.');

        return back();
    }
}

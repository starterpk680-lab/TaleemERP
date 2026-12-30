<?php

namespace App\Http\Controllers\Admin;

use App\Core\Permissions\PermissionRegistry;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Subscription plans with limits and modules. No public prices. */
class PlanController extends Controller
{
    public function index(): Response
    {
        $counts = Institution::query()->selectRaw('plan_id, count(*) as total')->groupBy('plan_id')->pluck('total', 'plan_id');

        return Inertia::render('admin/plans/index', [
            'plans' => Plan::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (Plan $p) => [
                ...$p->only(['id', 'name', 'slug', 'description', 'max_students', 'max_staff', 'max_branches', 'storage_mb', 'duration_days', 'trial_days', 'is_public', 'is_featured', 'status', 'sort_order']),
                'features' => $p->features ?? [],
                'modules' => $p->moduleKeys(),
                'institutions' => (int) ($counts[$p->id] ?? 0),
            ]),
            'modules' => collect(PermissionRegistry::modules())->map(fn ($m, $k) => ['key' => $k, 'name' => $m['name'], 'core' => $m['core'], 'description' => $m['description']])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $plan = Plan::query()->create($data['plan']);
        $plan->syncModules($data['modules']);
        $this->toast("Plan {$plan->name} created.");

        return back();
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);
        $plan->update($data['plan']);
        $plan->syncModules($data['modules']);
        $this->toast("Plan {$plan->name} saved.");

        return back();
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if (Institution::query()->where('plan_id', $plan->id)->exists() || $plan->institutions()->exists()) {
            $plan->update(['status' => 'inactive', 'is_public' => false]);
            $this->toast('This plan is in use, so it was deactivated instead of deleted.', 'warning');

            return back();
        }

        $plan->delete();
        $this->toast('Plan deleted.');

        return back();
    }

    /** @return array{plan: array<string, mixed>, modules: list<string>} */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $optional = ['nullable', 'integer', 'min:1', 'max:10000000'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('plans', 'name')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'features' => ['array', 'max:12'],
            'features.*' => ['string', 'max:120'],
            'max_students' => $optional,
            'max_staff' => $optional,
            'max_branches' => $optional,
            'storage_mb' => $optional,
            'duration_days' => ['required', 'integer', 'min:1', 'max:1830'],
            'trial_days' => ['required', 'integer', 'min:1', 'max:90'],
            'is_public' => ['boolean'],
            'is_featured' => ['boolean'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'modules' => ['array'],
            'modules.*' => [Rule::in(array_keys(PermissionRegistry::modules()))],
        ]);

        $modules = array_values(array_diff($data['modules'] ?? [], PermissionRegistry::coreModuleKeys()));
        unset($data['modules']);
        $data['features'] = array_values(array_filter($data['features'] ?? [], fn ($f) => trim($f) !== ''));
        $data['slug'] = $plan?->slug ?? Str::slug($data['name']).(Plan::query()->where('slug', Str::slug($data['name']))->exists() ? '-'.Str::lower(Str::random(4)) : '');
        $data['sort_order'] ??= 0;

        return ['plan' => $data, 'modules' => $modules];
    }
}

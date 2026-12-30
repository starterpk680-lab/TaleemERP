<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Modules\Users\PermissionMatrix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Institution roles: the default ones can be edited; custom ones can be added. */
class RoleController extends Controller
{
    public function __construct(private TenantContext $tenant, private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        return Inertia::render('tenant/roles', [
            'roles' => Role::query()->inCurrentTenant()->withCount('users')->with('permissions:id,name')->orderByDesc('is_system')->orderBy('name')->get()
                ->map(fn (Role $r) => [...$r->only(['id', 'key', 'name', 'description', 'is_system', 'users_count']), 'permissions' => $r->permissions->pluck('name')]),
            'matrix' => PermissionMatrix::for($this->tenant->require()),
            'grantable' => PermissionMatrix::grantable($actor),
            'actorIsOwner' => (bool) $actor->is_owner,
            'can' => ['create' => $actor->hasPermission('roles.create'), 'edit' => $actor->hasPermission('roles.edit'), 'delete' => $actor->hasPermission('roles.delete')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = new Role(['name' => $data['name'], 'description' => $data['description'] ?? null, 'key' => Str::slug($data['name'], '_').'_'.Str::lower(Str::random(4)), 'is_system' => false]);
        $role->institution_id = $this->tenant->id();
        $role->save();
        $this->syncPermissions($role, $data['permissions'] ?? [], $request);
        $this->toast("Role “{$role->name}” created.");

        return back();
    }

    public function update(Request $request, int $role): RedirectResponse
    {
        $model = Role::query()->inCurrentTenant()->findOrFail($role);
        $data = $this->validated($request, $model);
        $model->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $this->syncPermissions($model, $data['permissions'] ?? [], $request);
        $this->toast('Role saved. It applies to everyone with this role straight away.');

        return back();
    }

    public function destroy(int $role): RedirectResponse
    {
        $model = Role::query()->inCurrentTenant()->withCount('users')->findOrFail($role);
        if ($model->users_count > 0) {
            return back()->withErrors(['role' => "{$model->users_count} user(s) have this role. Give them another role first."]);
        }
        $model->delete();
        $this->toast('Role deleted.');

        return back();
    }

    /** @param list<string> $names */
    private function syncPermissions(Role $role, array $names, Request $request): void
    {
        $actor = $request->user();
        $valid = collect(PermissionMatrix::for($this->tenant->require()))->flatMap(fn ($m) => collect($m['groups'])->flatMap(fn ($g) => collect($g['permissions'])->pluck('name')))->all();
        $names = array_values(array_intersect($names, $valid));

        if (! $actor->is_owner) {
            $current = $role->permissions()->pluck('name')->all();
            $added = array_diff($names, $current);
            if (array_diff($added, PermissionMatrix::grantable($actor))) {
                throw ValidationException::withMessages(['permissions' => 'You can only add permissions that you have yourself.']);
            }
        }

        // Keep permissions of modules not in the current plan, so changing plans back restores them.
        $hidden = $role->permissions()->whereNotIn('name', $valid)->pluck('permissions.id')->all();
        $role->permissions()->sync([...Permission::query()->whereIn('name', $names)->pluck('id')->all(), ...$hidden]);
        $this->audit->log('role_permissions_changed', $role, "Permissions of role {$role->name} updated (".count($names).')');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('institution_id', $this->tenant->require()->id)->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:200'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);
    }
}

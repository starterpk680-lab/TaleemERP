<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\AccountLock;
use App\Core\Auth\DefaultPassword;
use App\Core\Auth\StaffUsername;
use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Users\PermissionMatrix;
use App\Rules\PakistaniMobile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Sub-users of the institution: accounts, roles, branch access and individual permissions. */
class UserController extends Controller
{
    public function __construct(private TenantContext $tenant, private AuditLogger $audit) {}

    public function index(Request $request, PlanLimits $limits): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $role = $request->query('role');
        $actor = $request->user();
        $slug = $this->tenant->require()->slug;
        $username = Str::endsWith(Str::lower($search), '@'.$slug) ? Str::beforeLast($search, '@') : $search;

        $items = User::query()->inCurrentTenant()->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($role, fn ($q) => $q->whereHas('roles', fn ($r) => $r->whereKey($role)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('username', 'like', "%{$username}%")->orWhere('phone', 'like', '%'.(PhoneNumber::normalize($search) ?? $search).'%')))
            ->with(['roles:id,name', 'branches:id,name'])
            ->orderByDesc('is_owner')->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (User $u) => $this->row($u));

        return Inertia::render('tenant/users/index', [
            'items' => $items,
            'filters' => ['search' => $search, 'status' => $status, 'role' => $role],
            'roles' => Role::query()->inCurrentTenant()->orderBy('name')->get(['id', 'name']),
            'usage' => $limits->usage($this->tenant->require())['staff'],
            'can' => ['create' => $actor->hasPermission('users.create'), 'edit' => $actor->hasPermission('users.edit'), 'permissions' => $actor->hasPermission('users.permissions'),
                'reset' => $actor->hasPermission('users.edit') || $actor->hasPermission('users.reset_password')],
            // Shown only to people who may reset passwords.
            'defaultPassword' => $actor->hasPermission('users.edit') || $actor->hasPermission('users.reset_password')
                ? ['value' => app(DefaultPassword::class)->get($this->tenant->require())] : null,
        ]);
    }

    /** A free username made from the name (the form asks while the name is typed). */
    public function suggestUsername(Request $request, StaffUsername $usernames): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);

        return response()->json(['username' => $usernames->suggest($this->tenant->require(), $data['name'])]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('tenant/users/form', $this->formProps($request, null));
    }

    public function store(Request $request, PlanLimits $limits): RedirectResponse
    {
        $limits->assertCanAdd($this->tenant->require(), 'staff');
        $data = $this->validated($request);
        $picked = app(DefaultPassword::class)->pick($this->tenant->require(), $data['password'] ?? null, 10);
        $password = $picked['password'];

        $user = DB::transaction(function () use ($data, $password, $request) {
            $user = new User([
                'name' => $data['name'], 'email' => $data['email'], 'username' => $data['username'], 'phone' => $data['phone'],
                'password' => $password, 'user_type' => $data['user_type'], 'status' => User::STATUS_ACTIVE, 'must_change_password' => true,
            ]);
            $user->institution_id = $this->tenant->id();
            $user->created_by = $request->user()->id;
            // Accounts made by the school count as confirmed: only owners ever confirm their email.
            $user->email_verified_at = $data['email'] ? now() : null;
            $user->save();
            $this->syncRelations($user, $data, $request->user());

            return $user;
        });

        $this->audit->log('user_created', $user, "Account created for {$user->name}");
        $request->session()->flash('credentials', ['name' => $user->name, 'login' => $user->signInName(), 'password' => $password, 'default' => $picked['default'], 'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])]);
        $this->toast("Account created for {$user->name}.");

        return redirect()->route('tenant.users.index', ['institution' => $this->tenant->require()->slug]);
    }

    public function edit(Request $request, int $user): Response
    {
        return Inertia::render('tenant/users/form', $this->formProps($request, $this->find($user)));
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $model = $this->find($user);
        $this->guardTarget($request->user(), $model);
        $data = $this->validated($request, $model);

        DB::transaction(function () use ($model, $data, $request) {
            $model->fill(['name' => $data['name'], 'email' => $data['email'], 'username' => $data['username'], 'phone' => $data['phone'], 'user_type' => $data['user_type']]);
            if ($model->isDirty('email')) {
                $model->email_verified_at = $model->email ? now() : null; // set by the school, so confirmed
            }
            $model->save();
            $this->syncRelations($model, $data, $request->user());
        });
        $this->toast('Account saved.');

        return redirect()->route('tenant.users.index', ['institution' => $this->tenant->require()->slug]);
    }

    public function toggleStatus(Request $request, int $user): RedirectResponse
    {
        $model = $this->find($user);
        $this->guardTarget($request->user(), $model);
        if ($model->id === $request->user()->id) {
            return back()->withErrors(['user' => 'You cannot deactivate your own account.']);
        }
        if ($model->status !== User::STATUS_ACTIVE) {
            app(PlanLimits::class)->assertCanAdd($this->tenant->require(), 'staff', 0);
        }
        $model->forceFill(['status' => $model->status === User::STATUS_ACTIVE ? User::STATUS_INACTIVE : User::STATUS_ACTIVE])->save();
        $model->forceFill(['remember_token' => Str::random(60)])->saveQuietly(); // ends "remember me" sessions
        $this->audit->log($model->status === User::STATUS_ACTIVE ? 'user_activated' : 'user_deactivated', $model, ($model->status === User::STATUS_ACTIVE ? 'Activated ' : 'Deactivated ').$model->name);
        $this->toast($model->status === User::STATUS_ACTIVE ? "{$model->name} can sign in again." : "{$model->name} can no longer sign in. Their records are kept.");

        return back();
    }

    public function resetPassword(Request $request, int $user): RedirectResponse
    {
        $model = $this->find($user);
        $this->guardTarget($request->user(), $model);
        self::guardReset($request->user(), $model);
        $data = $request->validate(['password' => ['nullable', 'string', Password::defaults()]]);
        $picked = app(DefaultPassword::class)->pick($this->tenant->require(), $data['password'] ?? null, 10);

        self::applyReset($model, $picked['password']);
        $this->audit->log('password_reset_by_admin', $model, "Password reset for {$model->name}".($picked['default'] ? ' (school default password)' : ''));
        $request->session()->flash('credentials', ['name' => $model->name, 'login' => $model->signInName(), 'password' => $picked['password'], 'default' => $picked['default'], 'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])]);
        $this->toast(($picked['default'] ? 'Password reset to the school’s default password.' : 'Temporary password set.').' They will be asked to change it when they sign in.');

        return back();
    }

    /** Users → Default password: used for every new login and reset when no password is typed. */
    public function defaultPassword(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['nullable', 'string', 'min:'.DefaultPassword::MIN, 'max:64']]);
        $password = $data['password'] ?? null;
        app(DefaultPassword::class)->set($this->tenant->require(), $password);
        $this->audit->log($password ? 'default_password_set' : 'default_password_removed', null, $password ? 'Default password for new and reset logins was changed' : 'Default password removed (random passwords are used)');
        $this->toast($password ? 'Default password saved. New logins and password resets will use it.' : 'Default password removed. Random passwords will be used.');

        return back();
    }

    /** Powers over accounts and the school itself: a reset must never hand these to someone who lacks them. */
    private const CONTROL = ['users.create', 'users.edit', 'users.delete', 'users.permissions', 'users.reset_password',
        'roles.create', 'roles.edit', 'roles.delete', 'settings.edit', 'attendance.rules', 'billing.pay'];

    /**
     * Principals reset passwords of staff, parents and students — but never the owner's, and never
     * an account that can manage accounts or school settings in ways they cannot (a reset would let
     * them sign in as it and take that control).
     */
    public static function guardReset(User $actor, User $target): void
    {
        abort_if($target->is_owner && $actor->id !== $target->id, 403, 'Only the owner can reset the owner’s password.');
        if ($actor->is_owner || $actor->id === $target->id) {
            return;
        }
        $names = fn (User $u) => array_keys(array_filter($u->effectivePermissions())); // name => true
        $extra = array_intersect(array_diff($names($target), $names($actor)), self::CONTROL);
        abort_if($extra !== [], 403, "{$target->name} can manage accounts or settings that you cannot, so only the owner can reset this password.");
    }

    public static function applyReset(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();
        $user->tokens()->delete(); // signs the phone apps out too
        AccountLock::unlock($user); // a reset also unlocks an account locked by wrong passwords
    }

    public function permissions(Request $request, int $user): Response|RedirectResponse
    {
        $model = $this->find($user);
        if ($model->is_owner) {
            $this->toast('The owner always has every permission in your plan.', 'info');

            return redirect()->route('tenant.users.index', ['institution' => $this->tenant->require()->slug]);
        }
        $roleNames = $model->roles()->with('permissions:id,name')->get()->flatMap(fn (Role $r) => $r->permissions->pluck('name'))->unique()->values();
        $overrides = $model->directPermissions()->get()->mapWithKeys(fn ($p) => [$p->name => $p->pivot->granted ? 'grant' : 'deny']);

        return Inertia::render('tenant/users/permissions', [
            'user' => [...$model->only(['id', 'name', 'is_owner']), 'roles' => $model->roles()->pluck('name')],
            'matrix' => PermissionMatrix::for($this->tenant->require()),
            'fromRoles' => $roleNames,
            'overrides' => $overrides,
            'grantable' => PermissionMatrix::grantable($request->user()),
            'actorIsOwner' => (bool) $request->user()->is_owner,
        ]);
    }

    public function updatePermissions(Request $request, int $user): RedirectResponse
    {
        $model = $this->find($user);
        abort_if($model->is_owner, 403, 'The owner always has every permission.');
        $data = $request->validate(['overrides' => ['present', 'array'], 'overrides.*' => [Rule::in(['grant', 'deny'])]]);

        $valid = collect(PermissionMatrix::for($this->tenant->require()))->flatMap(fn ($m) => collect($m['groups'])->flatMap(fn ($g) => collect($g['permissions'])->pluck('name')))->all();
        $grantable = PermissionMatrix::grantable($request->user());
        $sync = [];
        foreach ($data['overrides'] as $name => $mode) {
            if (! in_array($name, $valid, true)) {
                continue;
            }
            if ($mode === 'grant' && ! $request->user()->is_owner && ! in_array($name, $grantable, true)) {
                throw ValidationException::withMessages(['overrides' => 'You can only give permissions that you have yourself.']);
            }
            $id = Permission::query()->where('name', $name)->value('id');
            if ($id) {
                $sync[$id] = ['granted' => $mode === 'grant'];
            }
        }
        $model->directPermissions()->sync($sync);
        $model->flushPermissionCache();
        $this->audit->log('user_permissions_changed', $model, 'Individual permissions changed for '.$model->name.' ('.count($sync).' overrides)');
        $this->toast('Permissions saved.');

        return back();
    }

    // ----------------------------------------------------------------- helpers

    private function find(int $id): User
    {
        return User::query()->inCurrentTenant()->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])->findOrFail($id);
    }

    /** The owner can't be changed by other users; nobody edits the owner's roles or status. */
    private function guardTarget(User $actor, User $target): void
    {
        if ($target->is_owner && $actor->id !== $target->id) {
            abort(403, 'The institution owner can only be changed by the owner or TaleemERP support.');
        }
    }

    /** @return array<string, mixed> */
    private function formProps(Request $request, ?User $user): array
    {
        $actor = $request->user();
        $linked = Employee::query()->withoutGlobalScope('branch')->whereNotNull('user_id')->when($user, fn ($q) => $q->where('user_id', '!=', $user->id))->pluck('id');

        return [
            'user' => $user ? [
                ...$user->only(['id', 'name', 'email', 'username', 'user_type', 'status', 'is_owner']),
                'phone' => PhoneNumber::display($user->phone),
                'roles' => $user->roles()->pluck('roles.id'),
                'branches' => $user->branches()->pluck('branches.id'),
                'employee_id' => $user->employee?->id,
            ] : null,
            'roles' => Role::query()->inCurrentTenant()->withCount('permissions')->orderBy('name')->get(['id', 'name', 'description', 'key']),
            'campuses' => $actor->accessibleBranches()->get(['id', 'name', 'is_main']),
            'employees' => Employee::query()->withoutGlobalScope('branch')->active()->whereNotIn('id', $linked)->orderBy('name')->get(['id', 'name', 'designation', 'phone', 'email', 'is_teacher']),
            'slug' => $this->tenant->require()->slug,
            // "Create login" from the Staff page pre-fills the form from the staff record.
            'prefill' => ! $user && $request->integer('employee') ? Employee::query()->withoutGlobalScope('branch')->whereNull('user_id')->find($request->integer('employee'))?->only(['id', 'name', 'email', 'phone', 'is_teacher']) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $tenantId = $this->tenant->require()->id;
        // The whole login may be typed: ahmed.khan@al-noor.
        $username = Str::chopEnd(strtolower(trim((string) $request->input('username'))), '@'.$this->tenant->require()->slug);
        $request->merge(['username' => $username !== '' ? $username : null, 'email' => $request->filled('email') ? strtolower(trim((string) $request->input('email'))) : null]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'user_type' => ['required', Rule::in([User::TYPE_STAFF, User::TYPE_TEACHER])],
            'email' => ['nullable', 'required_without_all:username,phone', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user?->id)],
            'username' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->where('institution_id', $tenantId)->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'password' => [$user ? 'prohibited' : 'nullable', 'string', Password::defaults()],
            'roles' => ['array'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')->where('institution_id', $tenantId)],
            'branches' => ['array'],
            'branches.*' => ['integer'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('institution_id', $tenantId)->whereNull('deleted_at')],
        ], ['email.required_without_all' => 'Give at least one way to sign in: email, username or mobile number.', 'email.unique' => 'This email cannot be used here. Leave it empty: the person can sign in with the mobile number.', 'username.regex' => 'Use lowercase letters, numbers, dots, dashes or underscores.']);

        $data += ['email' => null, 'username' => null, 'password' => null, 'roles' => [], 'branches' => [], 'employee_id' => null];
        $data['phone'] = PhoneNumber::normalize($data['phone'] ?? null);
        if ($data['phone'] && User::query()->where('institution_id', $tenantId)->where('phone', $data['phone'])->when($user, fn ($q) => $q->whereKeyNot($user->id))->exists()) {
            throw ValidationException::withMessages(['phone' => 'Another account in your institution already uses this mobile number.']);
        }

        // Only branches the acting user can access may be given.
        $allowed = $request->user()->accessibleBranches()->pluck('id')->all();
        if (array_diff($data['branches'] ?? [], $allowed)) {
            throw ValidationException::withMessages(['branches' => 'You can only give access to branches you can access yourself.']);
        }
        if (! $user?->is_owner && empty($data['branches'])) {
            throw ValidationException::withMessages(['branches' => 'Choose at least one branch this person works in.']);
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function syncRelations(User $user, array $data, User $actor): void
    {
        if (! $user->is_owner) {
            // Non-owners can only give roles whose permissions they hold themselves.
            if (! $actor->is_owner && ! empty($data['roles'])) {
                $mine = PermissionMatrix::grantable($actor);
                $needed = Role::query()->whereIn('id', $data['roles'])->with('permissions:id,name')->get()->flatMap(fn ($r) => $r->permissions->pluck('name'))->unique();
                if ($needed->diff($mine)->isNotEmpty()) {
                    throw ValidationException::withMessages(['roles' => 'You can only give roles whose permissions you have yourself.']);
                }
            }
            $user->roles()->sync($data['roles'] ?? []);
            $user->branches()->sync($data['branches'] ?? []);
        }

        Employee::query()->withoutGlobalScope('branch')->where('user_id', $user->id)->when($data['employee_id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))->update(['user_id' => null]);
        if (! empty($data['employee_id'])) {
            Employee::query()->withoutGlobalScope('branch')->whereKey($data['employee_id'])->update(['user_id' => $user->id]);
        }
        $user->flushPermissionCache();
    }

    /** @return array<string, mixed> */
    private function row(User $u): array
    {
        return [
            ...$u->only(['id', 'name', 'email', 'user_type', 'status', 'is_owner', 'must_change_password']),
            'username' => $u->usernameAt($this->tenant->require()->slug),
            'phone' => PhoneNumber::display($u->phone),
            'roles' => $u->is_owner ? ['Owner / Admin'] : $u->roles->pluck('name'),
            'branches' => $u->is_owner ? ['All branches'] : $u->branches->pluck('name'),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'locked' => $u->isLocked(), // after too many wrong passwords; a reset unlocks
        ];
    }
}

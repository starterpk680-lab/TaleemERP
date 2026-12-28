<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Auth\LoginName;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Users are NOT globally tenant-scoped (the auth guard and Super Admins must
 * load them without a tenant). Tenant code must always use
 * User::inCurrentTenant(); the tenant isolation test-suite enforces this.
 *
 * @property int $id
 * @property int|null $institution_id
 * @property string $user_type
 * @property string $name
 * @property string|null $email
 * @property string|null $username
 * @property string|null $phone
 * @property string $status
 * @property bool $is_owner
 * @property bool $must_change_password
 * @property Institution|null $institution
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, SoftDeletes;

    use HasApiTokens;

    public const TYPE_SUPER_ADMIN = 'super_admin';

    public const TYPE_STAFF = 'staff';

    public const TYPE_TEACHER = 'teacher';

    public const TYPE_STUDENT = 'student';

    public const TYPE_PARENT = 'parent';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_LOCKED = 'locked';

    /** Columns users may never mass-assign from a request. */
    protected $fillable = [
        'name', 'email', 'username', 'phone', 'password', 'user_type', 'status',
        'must_change_password', 'appearance',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** @var list<string> */
    protected array $auditExclude = ['password', 'remember_token', 'last_login_at', 'last_login_ip', 'failed_logins', 'failed_login_log'];

    /** @var array<string, bool>|null */
    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'must_change_password' => 'boolean',
            'preferences' => 'array',
            'failed_login_log' => 'array',
            'locked_at' => 'datetime',
            'password_requested_at' => 'datetime',
        ];
    }

    // ---------------------------------------------------------------- relations

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** Direct per-user overrides (pivot `granted`: true = add, false = remove). */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withPivot('granted');
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class)->withoutGlobalScope('branch');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    // ------------------------------------------------------------------- scopes

    public function scopeInCurrentTenant(Builder $query): Builder
    {
        return $query->where('institution_id', app(TenantContext::class)->require()->getKey());
    }

    // ------------------------------------------------------------------ helpers

    public function isSuperAdmin(): bool
    {
        return $this->user_type === self::TYPE_SUPER_ADMIN && $this->institution_id === null;
    }

    public function isPortalUser(): bool
    {
        return in_array($this->user_type, [self::TYPE_STUDENT, self::TYPE_PARENT], true);
    }

    /** Locked after too many wrong passwords (App\Core\Auth\AccountLock). */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** Where this user should land after signing in. */
    public function homeUrl(): string
    {
        if ($this->isSuperAdmin()) {
            return route('admin.dashboard');
        }

        $slug = $this->institution?->slug;

        if ($slug === null) {
            return route('home');
        }

        return $this->isPortalUser()
            ? route('tenant.portal', ['institution' => $slug])
            : route('tenant.dashboard', ['institution' => $slug]);
    }

    /** Branches this user may work in (owners: all branches of their institution). */
    public function accessibleBranches(): Builder
    {
        $query = Branch::query()->where('institution_id', $this->institution_id)->where('status', 'active');

        if (! $this->is_owner) {
            $query->whereHas('users', fn (Builder $q) => $q->whereKey($this->getKey()));
        }

        return $query->orderByDesc('is_main')->orderBy('name');
    }

    // -------------------------------------------------------------- permissions

    /**
     * Effective permission check.
     *
     * Super Admin: every platform.* permission (tenant data only via impersonation).
     * Owner: every tenant permission of enabled modules.
     * Others: role permissions + direct grants − direct denials, limited to enabled modules.
     */
    public function hasPermission(string $permission): bool
    {
        return $this->effectivePermissions()[$permission] ?? false;
    }

    /** @param  iterable<string>  $permissions */
    public function hasAnyPermission(iterable $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, bool> */
    public function effectivePermissions(): array
    {
        if ($this->permissionCache !== null) {
            return $this->permissionCache;
        }

        if (! $this->isActive()) {
            return $this->permissionCache = [];
        }

        if ($this->isSuperAdmin()) {
            return $this->permissionCache = array_fill_keys(array_keys(PermissionRegistry::platform()), true);
        }

        $institution = $this->institution;

        if ($institution === null) {
            return $this->permissionCache = [];
        }

        $enabled = $institution->enabledModules();

        if ($this->is_owner) {
            $names = [];
            foreach (PermissionRegistry::tenant() as $module => $permissions) {
                if (in_array($module, $enabled, true)) {
                    $names = [...$names, ...array_keys($permissions)];
                }
            }

            return $this->permissionCache = array_fill_keys($names, true);
        }

        // Students and parents only ever get the portal, whatever roles are attached.
        if ($this->isPortalUser()) {
            return $this->permissionCache = in_array('portal', $enabled, true) ? ['portal.access' => true] : [];
        }

        $fromRoles = Permission::query()
            ->join('permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('role_user.user_id', $this->getKey())
            ->where('roles.institution_id', $this->institution_id) // never inherit another tenant's role
            ->pluck('permissions.name')
            ->all();

        $set = array_fill_keys($fromRoles, true);

        foreach ($this->directPermissions()->get() as $permission) {
            if ($permission->pivot->granted) {
                $set[$permission->name] = true;
            } else {
                unset($set[$permission->name]);
            }
        }

        $set = array_filter(
            $set,
            fn (bool $_, string $name) => in_array(PermissionRegistry::moduleOf($name), $enabled, true),
            ARRAY_FILTER_USE_BOTH,
        );

        return $this->permissionCache = $set;
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
    }

    /** Email verification only applies to users who actually have an email. */
    public function hasVerifiedEmail(): bool
    {
        return $this->email === null || $this->email_verified_at !== null;
    }

    protected static function booted(): void
    {
        // A new password, or an account that is no longer active, signs the
        // person out of the mobile app everywhere (except the phone that just
        // changed the password itself).
        static::updated(function (self $user) {
            if ($user->wasChanged('password') || ($user->wasChanged('status') && $user->status !== self::STATUS_ACTIVE)) {
                $keep = $user->wasChanged('password') ? $user->currentAccessToken()?->getKey() : null;
                $user->tokens()->when($keep, fn ($q) => $q->whereKeyNot($keep))->delete();
            }
        });
    }

    /** What the profile corner shows under the name: Owner, the user's roles, or the account type. */
    /** Personal choices a person can switch (all on by default). */
    public const PREFERENCES = ['reminders_evening', 'reminders_morning'];

    /** @return array<string, bool> */
    public function preferenceValues(): array
    {
        return collect(self::PREFERENCES)->mapWithKeys(fn ($k) => [$k => $this->prefers($k)])->all();
    }

    /** @param  array<string, mixed>  $values */
    public function savePreferences(array $values): void
    {
        $clean = collect($values)->only(self::PREFERENCES)->map(fn ($v) => (bool) $v)->all();
        $this->forceFill(['preferences' => [...($this->preferences ?? []), ...$clean]])->save();
    }

    /** Personal choices (default on): reminders_evening, reminders_morning. */
    public function prefers(string $key, bool $default = true): bool
    {
        return (bool) (($this->preferences ?? [])[$key] ?? $default);
    }

    /** What this person types to sign in, ready to pass on: "0300-1234567 or ahmed.khan@al-noor". */
    public function signInName(): ?string
    {
        $this->loadMissing('institution');
        $names = array_filter([$this->phone ? PhoneNumber::display($this->phone) : $this->email, $this->usernameAt((string) $this->institution?->slug)]);

        return $names ? implode(' or ', $names) : null;
    }

    /** The username with the school's code, like an email. A CNIC used as username stays a number. */
    public function usernameAt(string $slug): ?string
    {
        return $this->username && LoginName::parse($this->username)->isUsername() ? "{$this->username}@{$slug}" : $this->username;
    }

    /** The branch used last opens at the next sign-in (ResolveBranch checks it is still theirs). */
    public function rememberBranch(int $branchId): void
    {
        $this->forceFill(['preferences' => [...($this->preferences ?? []), 'last_branch' => $branchId]])->saveQuietly();
    }

    public function roleLabel(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Super Admin';
        }
        if ($this->is_owner) {
            return 'Owner / Admin';
        }
        if (in_array($this->user_type, [self::TYPE_STUDENT, self::TYPE_PARENT], true)) {
            return $this->user_type === self::TYPE_PARENT ? 'Parent' : 'Student';
        }
        $roles = $this->roles()->where('roles.institution_id', $this->institution_id)->orderBy('roles.id')->pluck('roles.name');

        return match (true) {
            $roles->isEmpty() => 'Staff (no role yet)',
            $roles->count() <= 2 => $roles->implode(' · '),
            default => $roles->take(2)->implode(' · ').' +'.($roles->count() - 2),
        };
    }
}

<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A school / academy (tenant). Not itself tenant-scoped.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $status
 * @property array<string, mixed>|null $settings
 */
class Institution extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /**
     * The platform's own account, for the Super Admin's SMS phone (Marketing). No school can have this
     * address. It is left out of every query, so no list, number, sign-in or job meets it by accident;
     * withPlatform() is for the few places that serve its phone.
     */
    public const PLATFORM_SLUG = '_platform';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    public const TYPES = ['school', 'academy', 'coaching', 'tuition', 'institute'];

    public const TYPE_LABELS = ['school' => 'School', 'academy' => 'Academy', 'coaching' => 'Coaching centre', 'tuition' => 'Tuition centre', 'institute' => 'Institute'];

    /** @var list<string>|null */
    private ?array $enabledModulesCache = null;

    protected $fillable = [
        'slug', 'name', 'type', 'email', 'phone', 'city', 'address', 'logo_path', 'settings', 'status',
        'suspended_reason', 'suspended_at', 'owner_user_id',
    ];

    /** Columns maintained by the system only. */
    protected $guarded = ['plan_id', 'application_id', 'subscription_status', 'subscription_ends_at'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'suspended_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'closed_at' => 'datetime',
            'purge_after' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('platform', fn (Builder $q) => $q->where($q->qualifyColumn('slug'), '!=', self::PLATFORM_SLUG));
    }

    public static function withPlatform(): Builder
    {
        return static::query()->withoutGlobalScope('platform');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(InstitutionApplication::class, 'application_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** Closed by the platform: nobody can sign in; data kept until purge_after, then deleted (backup kept). */
    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Modules enabled for this institution: the modules of its plan, plus
     * core modules which are always on. An explicit settings.modules list
     * (Super Admin override) further restricts the plan's modules.
     *
     * @return list<string>
     */
    public function enabledModules(): array
    {
        if ($this->enabledModulesCache !== null) {
            return $this->enabledModulesCache;
        }

        $all = array_keys(PermissionRegistry::modules());
        $list = $this->plan_id && $this->plan ? array_values(array_intersect($all, $this->plan->moduleKeys())) : $all;

        $override = $this->settings['modules'] ?? null;
        if (is_array($override)) {
            $list = array_values(array_intersect($list, $override));
        }

        return $this->enabledModulesCache = array_values(array_unique([...PermissionRegistry::coreModuleKeys(), ...$list]));
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->enabledModules(), true);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? route('branding.institution-logo', ['institution' => $this->slug, 'v' => substr(md5($this->logo_path), 0, 8)]) : null;
    }

    public function mainBranch(): ?Branch
    {
        return app(TenantContext::class)->bypass(
            fn () => $this->branches()->withoutGlobalScopes()->where('is_main', true)->first()
        );
    }
}

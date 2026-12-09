<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Permissions\PermissionRegistry;
use App\Core\Tenancy\TenantContext;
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

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    public const TYPES = ['school', 'academy', 'coaching', 'tuition', 'institute'];

    protected $fillable = [
        'slug', 'name', 'type', 'email', 'phone', 'city', 'address', 'logo_path', 'settings', 'status',
        'suspended_reason', 'suspended_at', 'owner_user_id',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'suspended_at' => 'datetime',
        ];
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

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Modules enabled for this institution. Until subscription plans arrive
     * (Phase 2), an explicit list in settings.modules is honoured, otherwise
     * all modules are enabled. Core modules are always enabled.
     *
     * @return list<string>
     */
    public function enabledModules(): array
    {
        $all = array_keys(PermissionRegistry::modules());
        $configured = $this->settings['modules'] ?? null;
        $list = is_array($configured) ? array_values(array_intersect($all, $configured)) : $all;

        return array_values(array_unique([...PermissionRegistry::coreModuleKeys(), ...$list]));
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

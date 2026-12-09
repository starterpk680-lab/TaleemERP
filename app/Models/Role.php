<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Roles: institution_id NULL = platform role, otherwise belongs to a tenant.
 * Not globally scoped (platform roles must stay visible to the platform);
 * tenant code must use Role::inCurrentTenant().
 *
 * @property int $id
 * @property int|null $institution_id
 * @property string $key
 * @property string $name
 */
class Role extends Model
{
    use Auditable;

    protected $fillable = ['institution_id', 'key', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function scopeInCurrentTenant(Builder $query): Builder
    {
        return $query->where('institution_id', app(TenantContext::class)->require()->getKey());
    }
}

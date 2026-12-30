<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Subscription plan. Prices are never stored or shown publicly — the public
 * site shows "Request a quote"; agreed amounts live on payments/quotations.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int|null $max_students
 * @property int|null $max_staff
 * @property int|null $max_branches
 * @property int|null $storage_mb
 * @property int $duration_days
 * @property int $trial_days
 * @property string $status
 */
class Plan extends Model
{
    use Auditable, FlushesWebsiteCache, HasFactory;

    protected $fillable = [
        'name', 'slug', 'description', 'features', 'max_students', 'max_staff', 'max_branches',
        'storage_mb', 'duration_days', 'trial_days', 'is_public', 'is_featured', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_public' => 'boolean', 'is_featured' => 'boolean'];
    }

    public function institutions(): HasMany
    {
        return $this->hasMany(Institution::class);
    }

    /** @return list<string> */
    public function moduleKeys(): array
    {
        return DB::table('plan_modules')->where('plan_id', $this->id)->pluck('module_key')->all();
    }

    /** @param list<string> $keys */
    public function syncModules(array $keys): void
    {
        DB::transaction(function () use ($keys) {
            DB::table('plan_modules')->where('plan_id', $this->id)->delete();
            DB::table('plan_modules')->insert(array_map(fn ($k) => ['plan_id' => $this->id, 'module_key' => $k], array_values(array_unique($keys))));
        });
    }

    /** @return array<string, int|null> */
    public function limits(): array
    {
        return [
            'students' => $this->max_students,
            'staff' => $this->max_staff,
            'branches' => $this->max_branches,
            'storage_mb' => $this->storage_mb,
        ];
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function scopePublicOrdered(Builder $q): Builder
    {
        return $q->active()->where('is_public', true)->orderBy('sort_order')->orderBy('id');
    }
}

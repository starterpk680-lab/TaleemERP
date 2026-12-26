<?php

namespace App\Models\Academics;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AcademicSession extends Model
{
    use Auditable, BelongsToTenant;

    protected $fillable = ['name', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_current' => 'boolean'];
    }

    /** The current session of the current institution (null until one is created). */
    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderByDesc('starts_on');
    }
}

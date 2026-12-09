<?php

namespace App\Models\Academics;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A class / grade ("Class 5", "Matric"). Named SchoolClass because `class` is reserved. */
class SchoolClass extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    protected $table = 'classes';

    protected $fillable = ['name', 'numeric_level', 'sort_order', 'status'];

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'class_id')->orderBy('name');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class, 'class_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('numeric_level')->orderBy('sort_order')->orderBy('name');
    }
}

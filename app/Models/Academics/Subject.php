<?php

namespace App\Models\Academics;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use Auditable, BelongsToTenant, SoftDeletes;

    public const TYPES = ['theory' => 'Theory', 'practical' => 'Practical', 'both' => 'Theory & practical'];

    protected $fillable = ['name', 'code', 'type', 'is_optional'];

    protected function casts(): array
    {
        return ['is_optional' => 'boolean'];
    }
}

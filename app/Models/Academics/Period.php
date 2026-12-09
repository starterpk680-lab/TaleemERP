<?php

namespace App\Models\Academics;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A slot in the school day (per branch): "Period 1, 08:00–08:40", or a break. */
class Period extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['name', 'starts_at', 'ends_at', 'sort_order', 'is_break'];

    protected function casts(): array
    {
        return ['is_break' => 'boolean'];
    }
}

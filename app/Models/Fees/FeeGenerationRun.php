<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class FeeGenerationRun extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['kind', 'period', 'title', 'params', 'status', 'total', 'processed', 'created', 'skipped', 'error', 'created_by'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }
}

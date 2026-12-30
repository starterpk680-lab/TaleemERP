<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use BelongsToBranch, BelongsToTenant, SoftDeletes;

    protected $fillable = ['name', 'category', 'unit', 'location', 'min_stock'];

    protected function casts(): array
    {
        return ['min_stock' => 'float', 'stock' => 'float'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'item_id');
    }

    public function isLow(): bool
    {
        return $this->min_stock > 0 && $this->stock <= $this->min_stock;
    }
}

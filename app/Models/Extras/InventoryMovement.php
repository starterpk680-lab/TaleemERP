<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    use BelongsToTenant;

    public const TYPES = ['in' => 'Stock in', 'out' => 'Issued / used', 'adjust' => 'Adjustment'];

    protected $fillable = ['item_id', 'type', 'quantity', 'unit_cost', 'date', 'party', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'quantity' => 'float', 'unit_cost' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

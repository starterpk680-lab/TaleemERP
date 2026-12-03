<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'name', 'category', 'quantity', 'low_stock_threshold', 'supplier_name'];
}

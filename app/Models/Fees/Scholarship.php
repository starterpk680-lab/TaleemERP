<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Scholarship extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'discount_type', 'discount_value', 'fee_head_ids', 'is_active'];

    protected function casts(): array
    {
        return ['discount_value' => 'decimal:2', 'fee_head_ids' => 'array', 'is_active' => 'boolean'];
    }

    public function label(): string
    {
        return $this->discount_type === 'percent' ? rtrim(rtrim((string) $this->discount_value, '0'), '.').'%' : 'Rs '.number_format((float) $this->discount_value);
    }
}

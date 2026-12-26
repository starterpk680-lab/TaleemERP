<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's own fee for one fee head (overrides the class default). */
class StudentFeeProfile extends Model
{
    use BelongsToTenant;

    public const DISCOUNT_TYPES = ['none' => 'No discount', 'percent' => 'Percent', 'fixed' => 'Fixed amount'];

    protected $fillable = ['student_id', 'fee_head_id', 'amount', 'discount_type', 'discount_value', 'discount_reason', 'is_active', 'effective_from'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'discount_value' => 'decimal:2', 'is_active' => 'boolean', 'effective_from' => 'date'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    /** Amount after discount (never below zero). */
    public function net(): float
    {
        $amount = (float) $this->amount;
        $discount = match ($this->discount_type) {
            'percent' => $amount * min(100, (float) $this->discount_value) / 100,
            'fixed' => (float) $this->discount_value,
            default => 0.0,
        };

        return round(max(0, $amount - $discount), 2);
    }

    public function discountLabel(): ?string
    {
        return match ($this->discount_type) {
            'percent' => rtrim(rtrim(number_format((float) $this->discount_value, 2), '0'), '.').'%',
            'fixed' => 'Rs '.number_format((float) $this->discount_value),
            default => null,
        };
    }
}

<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeInvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'fee_head_id', 'description', 'amount', 'discount', 'discount_reason', 'net'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'discount' => 'decimal:2', 'net' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'invoice_id');
    }
}

<?php

namespace App\Models\Fees;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeePaymentAllocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['payment_id', 'invoice_id', 'amount', 'discount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'discount' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class, 'payment_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FeeInvoice::class, 'invoice_id');
    }
}

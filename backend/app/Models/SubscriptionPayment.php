<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPayment extends Model
{
    protected $fillable = [
        'institution_id',
        'subscription_id',
        'plan_id',
        'billing_cycle',
        'amount',
        'currency',
        'payment_method',
        'transaction_ref',
        'proof_path',
        'status',
        'submitted_by',
        'verified_by',
        'verified_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'verified_at' => 'datetime',
    ];
}

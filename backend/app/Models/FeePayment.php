<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class FeePayment extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'invoice_id',
        'student_id',
        'receipt_no',
        'amount',
        'payment_method',
        'reference_no',
        'paid_at',
        'received_by',
        'notes',
    ];

    protected $casts = ['paid_at' => 'datetime'];
}

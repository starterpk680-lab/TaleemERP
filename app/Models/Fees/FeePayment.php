<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fee payment. Never edited or deleted — mistakes are reversed. */
class FeePayment extends Model
{
    use BelongsToBranch, BelongsToTenant;

    public const METHODS = ['cash' => 'Cash', 'bank' => 'Bank transfer / deposit', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa', 'cheque' => 'Cheque', 'online' => 'Online'];

    protected $fillable = ['student_id', 'receipt_no', 'receipt_group', 'paid_on', 'amount', 'discount', 'discount_reason', 'method', 'reference', 'note', 'received_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'reversed_at' => 'datetime', 'amount' => 'decimal:2', 'discount' => 'decimal:2'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FeePaymentAllocation::class, 'payment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}

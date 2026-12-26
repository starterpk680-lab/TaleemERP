<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of every change to a student's fee. */
class StudentFeeHistory extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'student_fee_history';

    protected $fillable = ['student_id', 'fee_head_id', 'old_amount', 'new_amount', 'old_discount', 'new_discount', 'effective_from', 'reason', 'changed_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'old_amount' => 'decimal:2', 'new_amount' => 'decimal:2'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

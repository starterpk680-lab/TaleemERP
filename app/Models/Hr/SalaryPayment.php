<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Salary paid out. Never edited or deleted — reversed with a reason. */
class SalaryPayment extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['payslip_id', 'employee_id', 'amount', 'paid_on', 'method', 'reference', 'paid_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'reversed_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}

<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryAdvance extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['employee_id', 'amount', 'given_on', 'method', 'reference', 'reason', 'installment', 'start_period', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['given_on' => 'date', 'amount' => 'decimal:2', 'installment' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(AdvanceRecovery::class, 'advance_id');
    }

    /** Recovered through finalized payroll only. */
    public function recovered(): float
    {
        return round((float) $this->recoveries()->whereHas('payslip.run', fn ($q) => $q->where('status', 'finalized'))->sum('amount'), 2);
    }

    public function remaining(): float
    {
        return max(0, round((float) $this->amount - $this->recovered(), 2));
    }
}

<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends Model
{
    use BelongsToTenant;

    protected $fillable = ['run_id', 'employee_id', 'basic', 'prorate', 'earnings', 'deductions', 'attendance', 'gross', 'absent_deduction', 'advance_deduction', 'bonus', 'bonus_note', 'other_deduction', 'other_deduction_note', 'total_deductions', 'net', 'paid', 'status'];

    protected function casts(): array
    {
        return [
            'earnings' => 'array', 'deductions' => 'array', 'attendance' => 'array', 'prorate' => 'float',
            'basic' => 'decimal:2', 'gross' => 'decimal:2', 'absent_deduction' => 'decimal:2', 'advance_deduction' => 'decimal:2', 'bonus' => 'decimal:2',
            'other_deduction' => 'decimal:2', 'total_deductions' => 'decimal:2', 'net' => 'decimal:2', 'paid' => 'decimal:2',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(AdvanceRecovery::class);
    }

    public function balance(): float
    {
        return max(0, round((float) $this->net - (float) $this->paid, 2));
    }

    /** Totals from the parts; keeps net ≥ 0. */
    public function recalculate(): void
    {
        $earn = collect($this->earnings)->sum('amount');
        $ded = collect($this->deductions)->sum('amount');
        $this->gross = round((float) $this->basic * $this->prorate + $earn + (float) $this->bonus, 2);
        $this->total_deductions = round($ded + (float) $this->absent_deduction + (float) $this->advance_deduction + (float) $this->other_deduction, 2);
        $this->net = max(0, round((float) $this->gross - (float) $this->total_deductions, 2));
        $this->paid = round((float) $this->payments()->where('status', 'valid')->sum('amount'), 2);
        $this->status = $this->paid <= 0 ? 'unpaid' : ($this->paid + 0.001 >= (float) $this->net ? 'paid' : 'partial');
        $this->save();
    }
}

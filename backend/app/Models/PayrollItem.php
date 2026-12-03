<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'payroll_id',
        'employee_id',
        'salary_structure_id',
        'slip_no',
        'basic_salary',
        'total_allowances',
        'bonuses',
        'attendance_deduction',
        'advance_loan_deduction',
        'other_deductions',
        'gross_salary',
        'net_salary',
        'payment_status',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class SalaryStructure extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'employee_id',
        'basic_salary',
        'house_allowance',
        'medical_allowance',
        'transport_allowance',
        'other_allowances',
        'bonuses',
        'tax_deduction',
        'provident_fund',
        'advance_deduction',
        'loan_deduction',
        'other_deductions',
        'gross_salary',
        'net_salary',
        'payment_frequency',
        'payment_method',
        'effective_from',
        'effective_to',
        'is_current',
        'revision_reason',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_current' => 'boolean',
    ];
}

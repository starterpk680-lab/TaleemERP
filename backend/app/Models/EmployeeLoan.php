<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class EmployeeLoan extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'employee_id', 'principal_amount', 'monthly_installment', 'remaining_balance', 'status'];
}

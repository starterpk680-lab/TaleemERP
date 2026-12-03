<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class SalaryAdvance extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'employee_id', 'amount', 'reason', 'issued_date', 'status'];

    protected $casts = ['issued_date' => 'date'];
}

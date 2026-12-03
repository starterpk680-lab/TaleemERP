<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class FeeRefund extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'payment_id', 'student_id', 'amount', 'reason', 'approved_by'];
}

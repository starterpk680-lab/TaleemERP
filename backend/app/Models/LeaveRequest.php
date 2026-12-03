<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'requester_type',
        'requester_id',
        'from_date',
        'to_date',
        'reason',
        'status',
        'reviewed_by',
    ];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date'];
}

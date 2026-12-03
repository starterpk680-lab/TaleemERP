<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class FeeLedgerEntry extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'student_id',
        'entry_type',
        'source_type',
        'source_id',
        'amount',
        'description',
        'created_by',
    ];
}

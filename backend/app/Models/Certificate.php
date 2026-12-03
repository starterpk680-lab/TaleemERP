<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'student_id', 'certificate_type', 'certificate_no', 'issued_date', 'remarks'];

    protected $casts = ['issued_date' => 'date'];
}

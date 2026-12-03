<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'name', 'exam_type', 'start_date', 'end_date', 'status'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];
}

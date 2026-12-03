<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'course_id', 'name', 'schedule_text', 'shift', 'capacity', 'instructor_user_id'];
}

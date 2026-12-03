<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'class_id', 'name', 'capacity', 'class_teacher_user_id'];
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class StudyMaterial extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'class_or_batch', 'subject_name', 'title', 'file_path'];
}

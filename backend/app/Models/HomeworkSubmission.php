<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class HomeworkSubmission extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'homework_id', 'student_id', 'submission_text', 'attachment_path', 'status', 'teacher_feedback'];
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMark extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'exam_id',
        'student_id',
        'subject_name',
        'obtained_marks',
        'max_marks',
        'grade',
        'is_approved',
    ];

    protected $casts = ['is_approved' => 'boolean'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}

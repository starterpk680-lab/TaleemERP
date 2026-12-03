<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class StudentEnrollment extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'student_id',
        'academic_year_id',
        'class_id',
        'section_id',
        'course_id',
        'batch_id',
        'roll_no',
        'status',
        'effective_from',
        'effective_to',
        'notes',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];
}

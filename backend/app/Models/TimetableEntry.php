<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class TimetableEntry extends Model
{
    use BelongsToInstitution;

    protected $table = 'timetables';

    protected $fillable = [
        'institution_id',
        'branch_id',
        'class_or_batch',
        'subject_name',
        'teacher_user_id',
        'teacher_name',
        'day_of_week',
        'period_number',
        'start_time',
        'end_time',
        'room',
        'is_break',
    ];

    protected $casts = ['is_break' => 'boolean'];
}

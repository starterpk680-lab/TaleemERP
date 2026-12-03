<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecord extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'attendee_type',
        'attendee_id',
        'attendance_date',
        'status',
        'remarks',
        'marked_by',
    ];

    protected $casts = ['attendance_date' => 'date'];
}

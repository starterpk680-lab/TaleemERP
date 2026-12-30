<?php

namespace App\Models\Attendance;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Students\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendance extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'leave' => 'Leave'];

    public const SHORT = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'leave' => 'Lv'];

    protected $table = 'student_attendance';

    protected $fillable = ['sheet_id', 'student_id', 'date', 'status', 'remark'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(AttendanceSheet::class, 'sheet_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch');
    }
}

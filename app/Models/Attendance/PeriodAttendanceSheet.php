<?php

namespace App\Models\Attendance;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\Period;
use App\Models\Academics\Subject;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodAttendanceSheet extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['session_id', 'class_id', 'section_id', 'date', 'period_id', 'subject_id', 'teacher_id', 'taken_by', 'present', 'absent', 'late', 'leave'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(PeriodAttendance::class, 'sheet_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withoutGlobalScope('branch');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'teacher_id')->withoutGlobalScope('branch');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}

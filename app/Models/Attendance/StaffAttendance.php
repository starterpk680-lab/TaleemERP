<?php

namespace App\Models\Attendance;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use App\Models\Hr\LeaveApplication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    use BelongsToBranch, BelongsToTenant;

    public const STATUSES = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'half_day' => 'Half day', 'leave' => 'Leave'];

    public const SHORT = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'half_day' => 'H', 'leave' => 'Lv'];

    protected $table = 'staff_attendance';

    protected $fillable = ['employee_id', 'date', 'status', 'check_in', 'check_out', 'remark', 'marked_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function leaveApplication(): BelongsTo
    {
        return $this->belongsTo(LeaveApplication::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}

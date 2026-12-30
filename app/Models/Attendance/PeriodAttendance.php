<?php

namespace App\Models\Attendance;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodAttendance extends Model
{
    use BelongsToTenant;

    protected $table = 'period_attendance';

    protected $fillable = ['sheet_id', 'student_id', 'date', 'status'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(PeriodAttendanceSheet::class, 'sheet_id');
    }
}

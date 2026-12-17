<?php

namespace App\Models\Attendance;

use App\Core\Records\RecordLock;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSheet extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $fillable = ['session_id', 'class_id', 'section_id', 'date', 'present', 'absent', 'late', 'leave', 'taken_by', 'locked_at', 'updated_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'locked_at' => 'datetime'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(StudentAttendance::class, 'sheet_id');
    }

    public function edits(): HasMany
    {
        return $this->hasMany(AttendanceEdit::class, 'sheet_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    /** Read-only under Settings → Record locking (student attendance). */
    public function isLocked(): bool
    {
        return $this->exists && app(RecordLock::class)->isLocked('student_attendance', $this->created_at);
    }

    public function total(): int
    {
        return $this->present + $this->absent + $this->late + $this->leave;
    }

    /** Present + late count as attended. */
    public function percent(): ?float
    {
        $t = $this->total();

        return $t ? round(($this->present + $this->late) * 100 / $t, 1) : null;
    }
}

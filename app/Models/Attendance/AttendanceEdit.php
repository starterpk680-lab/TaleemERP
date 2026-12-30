<?php

namespace App\Models\Attendance;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only log of changes to submitted attendance. */
class AttendanceEdit extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['sheet_id', 'student_id', 'from_status', 'to_status', 'reason', 'user_id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

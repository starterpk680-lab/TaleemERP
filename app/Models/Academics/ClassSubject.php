<?php

namespace App\Models\Academics;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A subject taught to a class in a session, with its subject teacher. */
class ClassSubject extends Model
{
    use BelongsToTenant;

    protected $fillable = ['session_id', 'class_id', 'subject_id', 'teacher_id', 'total_marks_default', 'periods_per_week'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'teacher_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}

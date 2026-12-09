<?php

namespace App\Models\Students;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row per student per session: class, section and roll number. */
class StudentEnrollment extends Model
{
    use BelongsToTenant;

    protected $fillable = ['student_id', 'session_id', 'class_id', 'section_id', 'roll_no', 'status', 'enrolled_on', 'left_on'];

    protected function casts(): array
    {
        return ['enrolled_on' => 'date', 'left_on' => 'date', 'roll_no' => 'integer'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function label(): string
    {
        return trim(($this->schoolClass?->name ?? '').' – '.($this->section?->name ?? ''), ' –');
    }
}

<?php

namespace App\Models\Exams;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Students\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResult extends Model
{
    use BelongsToTenant;

    protected $fillable = ['exam_id', 'student_id', 'class_id', 'section_id', 'obtained', 'total', 'percentage', 'grade', 'result', 'failed_subjects', 'position_class', 'position_section', 'subjects', 'attendance', 'remarks', 'calculated_at'];

    protected function casts(): array
    {
        return ['subjects' => 'array', 'attendance' => 'array', 'obtained' => 'float', 'total' => 'float', 'percentage' => 'float', 'calculated_at' => 'datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}

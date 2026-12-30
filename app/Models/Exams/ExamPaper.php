<?php

namespace App\Models\Exams;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamPaper extends Model
{
    use BelongsToTenant;

    protected $fillable = ['exam_id', 'class_id', 'subject_id', 'date', 'start_time', 'end_time', 'total_marks', 'pass_marks', 'room'];

    protected function casts(): array
    {
        return ['date' => 'date', 'total_marks' => 'float', 'pass_marks' => 'float'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class, 'paper_id');
    }

    public function passMarks(int $passPercent): float
    {
        return $this->pass_marks ?? round($this->total_marks * $passPercent / 100, 2);
    }
}

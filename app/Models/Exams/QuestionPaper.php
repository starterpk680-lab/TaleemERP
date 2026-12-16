<?php

namespace App\Models\Exams;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuestionPaper extends Model
{
    use BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const QUESTION_TYPES = ['mcq' => 'Multiple choice', 'true_false' => 'True / false', 'fill_blank' => 'Fill in the blank', 'short' => 'Short answer', 'long' => 'Long answer', 'matching' => 'Match the columns', 'custom' => 'Other'];

    protected $fillable = ['title', 'class_id', 'subject_id', 'exam_id', 'bank_subject_id', 'bank_level', 'version', 'header', 'content', 'total_marks', 'status', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['header' => 'array', 'content' => 'array', 'total_marks' => 'float', 'bank_level' => 'integer', 'bank_subject_id' => 'integer'];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

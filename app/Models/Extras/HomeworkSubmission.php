<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student's handed-in homework (latest version) and its review. */
class HomeworkSubmission extends Model
{
    use BelongsToTenant;

    public const SUBMITTED = 'submitted';

    public const RESUBMITTED = 'resubmitted';

    public const RETURNED = 'returned';

    public const COMPLETED = 'completed';

    public const LABELS = ['submitted' => 'Submitted', 'resubmitted' => 'Resubmitted', 'returned' => 'Returned for correction', 'completed' => 'Completed'];

    protected $fillable = ['homework_id', 'student_id', 'status', 'body', 'attachments', 'version', 'submitted_by', 'submitted_at', 'feedback', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /** Waiting for the teacher. */
    public function awaitingReview(): bool
    {
        return in_array($this->status, [self::SUBMITTED, self::RESUBMITTED], true);
    }

    public function homework(): BelongsTo
    {
        return $this->belongsTo(Homework::class)->withoutGlobalScope('branch');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(HomeworkSubmissionEvent::class, 'submission_id')->orderBy('id');
    }
}

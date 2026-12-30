<?php

namespace App\Models\QuestionBank;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One question. institution_id null = the shared bank (kept by the platform); otherwise a school's own bank.
 * Not tenant-scoped by a global scope on purpose: a school reads the shared bank too. Use visibleTo().
 */
class BankQuestion extends Model
{
    use SoftDeletes;

    protected $table = 'qb_questions';

    public const TYPES = [
        'mcq' => 'MCQ', 'true_false' => 'True / false', 'fill_blank' => 'Fill in the blank', 'short' => 'Short question',
        'long' => 'Long question', 'numerical' => 'Numerical', 'diagram' => 'Diagram',
    ];

    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    /** Class levels shared by every school (schools name their classes differently). */
    public const LEVELS = [-2 => 'Playgroup', -1 => 'Nursery', 0 => 'Prep / KG', 1 => 'Class 1', 2 => 'Class 2', 3 => 'Class 3', 4 => 'Class 4', 5 => 'Class 5',
        6 => 'Class 6', 7 => 'Class 7', 8 => 'Class 8', 9 => 'Class 9', 10 => 'Class 10', 11 => 'Class 11 (FA/FSc 1)', 12 => 'Class 12 (FA/FSc 2)'];

    protected $fillable = [
        'institution_id', 'scope_key', 'subject_id', 'level', 'chapter_id', 'topic_id', 'type', 'difficulty', 'marks', 'text', 'text_ur', 'options',
        'answer_index', 'answer', 'explanation', 'image_file_id', 'source', 'status', 'share_status', 'fingerprint', 'keywords', 'created_by', 'approved_by',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'marks' => 'float', 'level' => 'integer', 'answer_index' => 'integer', 'used_count' => 'integer', 'last_used_at' => 'datetime'];
    }

    /** What a school sees: its own questions plus the approved shared bank. */
    public function scopeVisibleTo(Builder $q, ?int $institutionId): Builder
    {
        return $q->where(fn ($w) => $w->where(fn ($s) => $s->where('scope_key', 0)->where('status', 'approved'))
            ->when($institutionId, fn ($x) => $x->orWhere('scope_key', $institutionId)));
    }

    public function isShared(): bool
    {
        return $this->scope_key === 0 || $this->institution_id === null;
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(BankSubject::class, 'subject_id');
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(BankChapter::class, 'chapter_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(BankTopic::class, 'topic_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Level from a school's class name ("Class 5", "Grade 5", "5th", "Nursery", "KG") or its order. */
    public static function levelOf(string $className, ?int $numericLevel = null): ?int
    {
        $n = mb_strtolower($className);
        if (preg_match('/play\s*group|pg\b/', $n)) {
            return -2;
        }
        if (str_contains($n, 'nursery')) {
            return -1;
        }
        if (preg_match('/\b(prep|kg|k\.g|kinder|montessori|reception)\b/', $n)) {
            return 0;
        }
        // College years before plain numbers ("1st year" is class 11, not class 1).
        if (str_contains($n, 'second year') || str_contains($n, '2nd year') || preg_match('/\b(fa|fsc|ics)[\s-]*(ii|2)\b/', $n)) {
            return 12;
        }
        if (preg_match('/\b(fa|fsc|ics|i\.com|first year|1st year)\b/', $n)) {
            return 11;
        }
        if (preg_match('/\b(1[0-2]|[1-9])(st|nd|rd|th)?\b/', $n, $m)) {
            return (int) $m[1];
        }

        return $numericLevel !== null && $numericLevel >= -2 && $numericLevel <= 12 ? $numericLevel : null;
    }
}

<?php

namespace App\Models\Exams;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\AcademicSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exam extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const TYPES = ['term' => 'Term exam', 'test' => 'Class test', 'monthly' => 'Monthly test', 'final' => 'Final / annual exam'];

    /** Made from a final exam (see ReExam), so it is not among the types to choose from. */
    public const REEXAM = 'reexam';

    protected $fillable = ['session_id', 'name', 'type', 'start_date', 'end_date', 'instructions', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'published_at' => 'datetime', 'results_sms_at' => 'datetime'];
    }

    /** The exams of this session, and re-exams of the last one that still go on after the new classes started. */
    public function scopeInSession(Builder $q, int $sessionId): Builder
    {
        return $q->where(fn ($w) => $w->where('session_id', $sessionId)
            ->orWhere(fn ($x) => $x->where('type', self::REEXAM)->whereNull('published_at')
                ->whereExists(fn ($s) => $s->from('academic_sessions')->where('id', $sessionId)->where('is_current', true))));
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function papers(): HasMany
    {
        return $this->hasMany(ExamPaper::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(ExamResult::class);
    }

    /** The final exam this is the re-exam of. */
    public function first(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reexam_of')->withoutGlobalScope('branch');
    }

    public function isReexam(): bool
    {
        return $this->type === self::REEXAM;
    }

    public function typeLabel(): string
    {
        return $this->isReexam() ? 'Re-exam' : (self::TYPES[$this->type] ?? $this->type);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}

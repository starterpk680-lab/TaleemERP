<?php

namespace App\Models\Exams;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\AcademicSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exam extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const TYPES = ['term' => 'Term exam', 'test' => 'Class test', 'monthly' => 'Monthly test', 'final' => 'Final / annual exam'];

    protected $fillable = ['session_id', 'name', 'type', 'start_date', 'end_date', 'instructions', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'published_at' => 'datetime', 'results_sms_at' => 'datetime'];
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

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}

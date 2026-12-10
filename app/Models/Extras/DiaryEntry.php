<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One diary / classwork entry for a class (optionally a section and subject) on a date. */
class DiaryEntry extends Model
{
    use BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const DRAFT = 'draft';

    public const SCHEDULED = 'scheduled';

    public const PUBLISHED = 'published';

    protected $fillable = ['session_id', 'class_id', 'section_id', 'subject_id', 'entry_date', 'title', 'body', 'attachments', 'status', 'publish_at', 'created_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'attachments' => 'array', 'publish_at' => 'datetime', 'published_at' => 'datetime'];
    }

    /** Visible to parents and students. */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', self::PUBLISHED);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

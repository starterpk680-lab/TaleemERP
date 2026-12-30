<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Homework extends Model
{
    use BelongsToBranch, BelongsToTenant, SoftDeletes;

    protected $table = 'homework';

    public const SUBMISSION_TYPES = ['none' => 'No hand-in (checked in class)', 'text' => 'Written answer', 'photo' => 'Photo of the work', 'document' => 'PDF / document', 'any' => 'Text, photos or files'];

    protected $fillable = ['session_id', 'class_id', 'section_id', 'subject_id', 'title', 'description', 'assigned_on', 'due_on', 'attachments', 'submission_type', 'allow_resubmit', 'created_by'];

    protected function casts(): array
    {
        return ['assigned_on' => 'date', 'due_on' => 'date', 'attachments' => 'array', 'allow_resubmit' => 'boolean'];
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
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

    public function checks(): HasMany
    {
        return $this->hasMany(HomeworkCheck::class);
    }
}

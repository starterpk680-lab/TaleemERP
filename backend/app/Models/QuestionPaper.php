<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionPaper extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'exam_id',
        'title',
        'subject_name',
        'class_or_batch',
        'total_marks',
        'duration_minutes',
        'layout_mode',
        'versions_count',
        'instructions',
        'status',
        'approved_by',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(QuestionPaperItem::class, 'paper_id')->orderBy('sort_order');
    }
}

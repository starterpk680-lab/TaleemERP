<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionPaperItem extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'paper_id', 'question_id', 'sort_order', 'marks_override', 'version_label'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}

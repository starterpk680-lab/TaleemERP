<?php

namespace App\Models\Exams;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMark extends Model
{
    use BelongsToTenant;

    protected $fillable = ['paper_id', 'student_id', 'marks', 'is_absent', 'remark', 'entered_by'];

    protected function casts(): array
    {
        return ['marks' => 'float', 'is_absent' => 'boolean'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }
}

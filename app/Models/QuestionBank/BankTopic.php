<?php

namespace App\Models\QuestionBank;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTopic extends Model
{
    protected $table = 'qb_topics';

    protected $fillable = ['chapter_id', 'title'];

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(BankChapter::class, 'chapter_id');
    }
}

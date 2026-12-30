<?php

namespace App\Models\QuestionBank;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A chapter of a subject at a class level. institution_id null = shared with every school. */
class BankChapter extends Model
{
    protected $table = 'qb_chapters';

    protected $fillable = ['institution_id', 'subject_id', 'level', 'number', 'title', 'title_ur'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'number' => 'integer'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(BankSubject::class, 'subject_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(BankQuestion::class, 'chapter_id');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(BankTopic::class, 'chapter_id')->orderBy('title');
    }
}

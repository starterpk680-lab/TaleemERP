<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'subject_id',
        'subject_name',
        'chapter',
        'topic',
        'question_type',
        'difficulty',
        'marks',
        'language_mode',
        'question_text_en',
        'question_text_ur',
        'options_json',
        'correct_answer',
        'explanation',
        'image_path',
    ];

    protected $casts = ['options_json' => 'array'];
}

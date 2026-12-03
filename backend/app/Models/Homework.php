<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Homework extends Model
{
    use BelongsToInstitution;

    protected $table = 'homework';

    protected $fillable = ['institution_id', 'branch_id', 'class_or_batch', 'subject_name', 'title', 'instructions', 'due_date', 'created_by'];

    protected $casts = ['due_date' => 'date'];

    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
    }
}

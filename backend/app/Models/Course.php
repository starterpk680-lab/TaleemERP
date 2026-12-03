<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'name', 'code', 'duration_weeks', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'course_id');
    }
}

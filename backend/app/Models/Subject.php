<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'name', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}

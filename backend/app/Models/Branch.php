<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'name',
        'code',
        'phone',
        'address',
        'is_main',
        'status',
    ];

    protected $casts = [
        'is_main' => 'boolean',
    ];
}

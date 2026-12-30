<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppearanceSetting extends Model
{
    protected $fillable = ['version', 'tokens', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['tokens' => 'array', 'is_active' => 'boolean'];
    }
}

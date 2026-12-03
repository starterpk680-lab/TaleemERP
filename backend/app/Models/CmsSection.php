<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CmsSection extends Model
{
    protected $fillable = ['section_key', 'title', 'subtitle', 'content_json', 'is_active', 'sort_order'];

    protected $casts = [
        'content_json' => 'array',
        'is_active' => 'boolean',
    ];
}

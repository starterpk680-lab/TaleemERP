<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    protected $fillable = ['author_name', 'role', 'institution_name', 'quote', 'is_placeholder', 'is_published', 'sort_order'];

    protected $casts = [
        'is_placeholder' => 'boolean',
        'is_published' => 'boolean',
    ];
}

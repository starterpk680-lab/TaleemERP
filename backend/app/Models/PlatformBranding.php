<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformBranding extends Model
{
    protected $table = 'platform_branding';

    protected $fillable = [
        'platform_name',
        'tagline',
        'logo_path',
        'logo_version',
        'favicon_path',
        'favicon_version',
        'primary_color',
        'secondary_color',
    ];
}

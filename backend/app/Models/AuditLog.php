<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'institution_id',
        'branch_id',
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'old_values_json',
        'new_values_json',
        'ip_address',
    ];

    protected $casts = [
        'old_values_json' => 'array',
        'new_values_json' => 'array',
    ];
}

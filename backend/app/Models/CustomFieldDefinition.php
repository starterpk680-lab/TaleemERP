<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class CustomFieldDefinition extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'entity_type',
        'step_name',
        'field_key',
        'label',
        'field_type',
        'options_json',
        'validation_rules_json',
        'is_required',
        'is_enabled',
        'sort_order',
    ];

    protected $casts = [
        'options_json' => 'array',
        'validation_rules_json' => 'array',
        'is_required' => 'boolean',
        'is_enabled' => 'boolean',
    ];
}

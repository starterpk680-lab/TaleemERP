<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class CustomFieldValue extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'definition_id', 'entity_id', 'value'];
}

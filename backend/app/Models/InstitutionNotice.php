<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class InstitutionNotice extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'title', 'body', 'audience'];
}

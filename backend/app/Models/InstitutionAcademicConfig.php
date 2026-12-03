<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class InstitutionAcademicConfig extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'academic_model', 'admission_no_prefix', 'auto_admission_no'];

    protected $casts = ['auto_admission_no' => 'boolean'];
}

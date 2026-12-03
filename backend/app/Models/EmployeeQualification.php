<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class EmployeeQualification extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'employee_id',
        'highest_qualification',
        'degree',
        'institution_name',
        'specialization',
        'passing_year',
        'experience_years',
        'skills',
    ];
}

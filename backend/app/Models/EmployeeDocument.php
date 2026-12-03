<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class EmployeeDocument extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'employee_id', 'document_type', 'file_name', 'storage_path'];
}

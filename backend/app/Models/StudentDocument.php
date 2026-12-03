<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class StudentDocument extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'student_id', 'document_type', 'file_name', 'storage_path', 'mime_type', 'size_bytes'];
}

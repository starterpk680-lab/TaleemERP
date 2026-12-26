<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    use BelongsToTenant;

    protected $fillable = ['employee_id', 'title', 'type', 'file_id', 'uploaded_by'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}

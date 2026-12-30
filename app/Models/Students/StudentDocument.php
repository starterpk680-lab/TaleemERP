<?php

namespace App\Models\Students;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocument extends Model
{
    use BelongsToTenant;

    public const TYPES = ['b_form' => 'B-Form / birth certificate', 'previous_result' => 'Previous result', 'leaving_certificate' => 'School leaving certificate', 'medical' => 'Medical', 'photo' => 'Photo', 'other' => 'Other'];

    protected $fillable = ['student_id', 'title', 'type', 'file_id', 'uploaded_by'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}

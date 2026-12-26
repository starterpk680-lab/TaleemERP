<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Certificate extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = ['template_id', 'student_id', 'serial_no', 'title', 'body', 'is_urdu', 'orientation', 'border', 'issued_on', 'issued_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'is_urdu' => 'boolean'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class)->withTrashed();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}

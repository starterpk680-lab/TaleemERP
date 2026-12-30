<?php

namespace App\Models\Academics;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Section extends Model
{
    use Auditable, BelongsToTenant, SoftDeletes;

    protected $fillable = ['class_id', 'name', 'capacity', 'room', 'class_teacher_id'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'class_teacher_id');
    }

    public function label(): string
    {
        return trim(($this->schoolClass?->name ?? '').' – '.$this->name, ' –');
    }
}

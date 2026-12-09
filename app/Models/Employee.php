<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Staff member. Phase 4 keeps the basic record so teachers can be assigned to
 * classes and timetables; salaries, documents and leave arrive in Phase 8.
 */
class Employee extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const TYPES = ['permanent' => 'Permanent', 'contract' => 'Contract', 'visiting' => 'Visiting', 'part_time' => 'Part-time'];

    public const STATUSES = ['active' => 'Active', 'resigned' => 'Resigned', 'terminated' => 'Terminated'];

    protected $fillable = ['employee_no', 'name', 'father_name', 'cnic', 'phone', 'email', 'designation', 'employment_type', 'joining_date', 'qualification', 'address', 'is_teacher', 'status', 'leaving_date', 'user_id'];

    protected function casts(): array
    {
        return ['joining_date' => 'date', 'leaving_date' => 'date', 'is_teacher' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function scopeTeachers(Builder $q): Builder
    {
        return $q->where('is_teacher', true);
    }
}

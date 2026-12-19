<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Staff member: HR record, salary structure, documents, leave and payslips. */
class Employee extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const TYPES = ['permanent' => 'Permanent', 'contract' => 'Contract', 'visiting' => 'Visiting', 'part_time' => 'Part-time'];

    public const STATUSES = ['active' => 'Active', 'resigned' => 'Resigned', 'terminated' => 'Terminated'];

    public const GENDERS = ['male' => 'Male', 'female' => 'Female'];

    protected array $auditExclude = ['bank_account_no'];

    public const DOCUMENT_TYPES = ['cnic' => 'CNIC copy', 'cv' => 'CV / resume', 'degree' => 'Degree / certificate', 'experience' => 'Experience letter', 'contract' => 'Contract / appointment letter', 'photo' => 'Photo', 'other' => 'Other'];

    protected $fillable = ['employee_no', 'name', 'father_name', 'gender', 'date_of_birth', 'cnic', 'phone', 'alt_phone', 'email', 'designation', 'department', 'employment_type', 'joining_date', 'qualification', 'address', 'is_teacher', 'status', 'leaving_date', 'user_id', 'emergency_contact_name', 'emergency_contact_phone', 'salary_method', 'bank_name', 'bank_account_title', 'bank_account_no'];

    protected function casts(): array
    {
        return ['joining_date' => 'date', 'leaving_date' => 'date', 'date_of_birth' => 'date', 'is_teacher' => 'boolean', 'basic_salary' => 'decimal:2'];
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo ? route('files.show', ['uuid' => $this->photo->uuid]) : null;
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Hr\EmployeeDocument::class)->latest();
    }

    public function salaryComponents(): HasMany
    {
        return $this->hasMany(Hr\EmployeeSalaryComponent::class);
    }

    public function salaryHistory(): HasMany
    {
        return $this->hasMany(Hr\SalaryHistory::class)->latest('id');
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

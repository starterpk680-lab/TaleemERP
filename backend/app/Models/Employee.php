<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'user_id',
        'employee_code',
        'category',
        'full_name',
        'father_name',
        'gender',
        'dob',
        'cnic',
        'phone',
        'alt_phone',
        'email',
        'current_address',
        'permanent_address',
        'city',
        'emergency_contact',
        'department',
        'designation',
        'employment_type',
        'lifecycle_status',
        'joining_date',
        'is_active',
        'is_draft',
    ];

    protected $casts = [
        'dob' => 'date',
        'joining_date' => 'date',
        'is_active' => 'boolean',
        'is_draft' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(EmployeeQualification::class);
    }

    public function salaryStructures(): HasMany
    {
        return $this->hasMany(SalaryStructure::class)->latest('effective_from');
    }

    public function currentSalary(): HasOne
    {
        return $this->hasOne(SalaryStructure::class)->where('is_current', true)->latestOfMany();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }
}

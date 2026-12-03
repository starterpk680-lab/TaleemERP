<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'user_id',
        'admission_no',
        'full_name',
        'gender',
        'dob',
        'blood_group',
        'b_form',
        'photo_path',
        'phone',
        'email',
        'current_address',
        'permanent_address',
        'city',
        'emergency_contact',
        'admission_status',
        'is_active',
        'is_draft',
        'admission_date',
    ];

    protected $casts = [
        'dob' => 'date',
        'admission_date' => 'date',
        'is_active' => 'boolean',
        'is_draft' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(GuardianParent::class, 'student_parents', 'student_id', 'parent_id')
            ->withPivot(['relationship', 'is_primary']);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->latest();
    }

    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)->where('status', 'active')->latestOfMany();
    }

    public function feeAgreements(): HasMany
    {
        return $this->hasMany(StudentFeeAgreement::class)->latest();
    }

    public function currentFeeAgreement(): HasOne
    {
        return $this->hasOne(StudentFeeAgreement::class)->where('is_current', true)->latestOfMany();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }
}

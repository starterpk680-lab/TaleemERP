<?php

namespace App\Models\Students;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\AcademicSession;
use App\Models\Branch;
use App\Models\Fees\StudentFeeProfile;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Student extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive', 'withdrawn' => 'Withdrawn', 'transferred' => 'Transferred', 'graduated' => 'Graduated'];

    public const GENDERS = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];

    protected $fillable = [
        'admission_no', 'name', 'father_name', 'mother_name', 'date_of_birth', 'gender', 'b_form_no', 'religion', 'blood_group', 'phone', 'email',
        'address', 'city', 'previous_school', 'admission_date', 'emergency_contact_name', 'emergency_contact_phone', 'medical_notes',
    ];

    /** @var list<string> */
    protected array $auditExclude = ['medical_notes'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admission_date' => 'date', 'left_on' => 'date', 'old_admission_nos' => 'array'];
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)->withPivot(['relation', 'is_primary'])->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->orderByDesc('enrolled_on')->orderByDesc('id');
    }

    /** By admission number, also one from before a re-admission. */
    public function scopeOrWhereAdmissionNo(Builder $q, string $no): Builder
    {
        return $q->orWhere('admission_no', $no)->orWhereRaw('LOWER(old_admission_nos) LIKE ?', ['%"'.addcslashes(mb_strtolower($no), '%_\\').'"%']);
    }

    /** Enrolment in the current session. */
    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)->whereIn('session_id', AcademicSession::query()->where('is_current', true)->select('id'));
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class)->latest();
    }

    public function history(): HasMany
    {
        return $this->hasMany(StudentStatusHistory::class)->orderByDesc('effective_on')->orderByDesc('id');
    }

    public function feeProfiles(): HasMany
    {
        return $this->hasMany(StudentFeeProfile::class);
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Other students who share any guardian with this one. @return Collection<int, Student> */
    public function siblings(): Collection
    {
        $guardianIds = $this->guardians()->pluck('guardians.id');
        if ($guardianIds->isEmpty()) {
            return collect();
        }

        return static::query()->withoutGlobalScope('branch')->whereKeyNot($this->id)
            ->whereHas('guardians', fn (Builder $q) => $q->whereIn('guardians.id', $guardianIds))
            ->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])
            ->orderBy('date_of_birth')->get();
    }

    public function primaryGuardian(): ?Guardian
    {
        return $this->guardians->firstWhere('pivot.is_primary', true) ?? $this->guardians->first();
    }

    public function photoUrl(): ?string
    {
        return $this->photo_file_id ? route('files.show', ['uuid' => $this->photo?->uuid]) : null;
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }
}

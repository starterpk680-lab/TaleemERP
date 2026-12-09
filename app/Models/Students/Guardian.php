<?php

namespace App\Models\Students;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A parent or guardian. One guardian can be linked to several students of the
 * same institution — siblings share their father/mother/guardian records, so
 * the family is managed (and later signs in to the parent portal) once.
 */
class Guardian extends Model
{
    use Auditable, BelongsToTenant;

    public const RELATIONS = ['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian'];

    protected $fillable = ['name', 'relation', 'relation_detail', 'cnic', 'phone', 'alt_phone', 'email', 'occupation', 'address'];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)->withPivot(['relation', 'is_primary'])->withTimestamps();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

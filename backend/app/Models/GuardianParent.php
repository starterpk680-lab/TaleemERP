<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GuardianParent extends Model
{
    use BelongsToInstitution;

    protected $table = 'parents';

    protected $fillable = [
        'institution_id',
        'user_id',
        'father_name',
        'father_cnic',
        'father_phone',
        'father_occupation',
        'mother_name',
        'mother_phone',
        'guardian_name',
        'guardian_relation',
        'guardian_phone',
        'email',
        'address',
    ];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_parents', 'parent_id', 'student_id')
            ->withPivot(['relationship', 'is_primary']);
    }
}

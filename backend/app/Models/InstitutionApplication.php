<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstitutionApplication extends Model
{
    protected $fillable = [
        'institution_name',
        'slug',
        'institution_type',
        'owner_name',
        'email',
        'phone',
        'city',
        'estimated_students',
        'requested_plan_id',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];
}

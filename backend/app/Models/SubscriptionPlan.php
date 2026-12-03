<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly_pkr',
        'price_yearly_pkr',
        'max_students',
        'max_staff',
        'max_branches',
        'features_json',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price_monthly_pkr' => 'decimal:2',
        'price_yearly_pkr' => 'decimal:2',
        'features_json' => 'array',
        'is_active' => 'boolean',
    ];
}

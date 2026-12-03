<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payroll extends Model
{
    use BelongsToInstitution;

    protected $fillable = [
        'institution_id',
        'branch_id',
        'payroll_month',
        'total_gross_pkr',
        'total_deductions_pkr',
        'total_net_pkr',
        'status',
        'approved_by',
        'approved_at',
        'paid_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }
}

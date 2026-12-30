<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalaryComponent extends Model
{
    use BelongsToTenant;

    protected $fillable = ['employee_id', 'component_id', 'value'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class);
    }
}

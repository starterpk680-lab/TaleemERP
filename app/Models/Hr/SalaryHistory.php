<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of salary changes. */
class SalaryHistory extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'salary_history';

    protected $fillable = ['employee_id', 'change', 'old_value', 'new_value', 'effective_from', 'reason', 'changed_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'old_value' => 'decimal:2', 'new_value' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

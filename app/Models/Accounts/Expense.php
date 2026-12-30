<?php

namespace App\Models\Accounts;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use Auditable, BelongsToBranch, BelongsToTenant, SoftDeletes;

    protected $fillable = ['category_id', 'spent_on', 'amount', 'payee', 'method', 'reference', 'description', 'attachment_file_id', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'approved_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'attachment_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

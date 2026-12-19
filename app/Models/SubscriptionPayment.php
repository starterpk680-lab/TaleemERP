<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Payment submitted by an institution for verification. Not tenant-scoped by
 * a global scope because Super Admin reviews all of them; tenant code always
 * filters by the current institution explicitly.
 *
 * @property int $id
 * @property string $uuid
 * @property int $institution_id
 * @property string $status
 * @property string $amount
 * @property int $duration_days
 */
class SubscriptionPayment extends Model
{
    use Auditable, HasUlids;

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const METHODS = ['jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'other' => 'Other'];

    protected $fillable = ['institution_id', 'plan_id', 'duration_days', 'amount', 'method', 'transaction_ref', 'payer_name', 'payer_phone', 'paid_on', 'receipt_file_id', 'notes', 'submitted_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'verified_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'receipt_file_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}

<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationRequest extends Model
{
    use Auditable, HasUlids;

    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];

    protected $guarded = ['id', 'uuid', 'status', 'quoted_amount', 'internal_notes', 'contacted_at', 'handled_by'];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime', 'quoted_amount' => 'decimal:2'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
